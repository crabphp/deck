import { useEffect, useId, useRef, useState, useSyncExternalStore, type ReactNode } from 'react';
import { Corner } from './act/Corner';
import { leaving, linkTo } from './address';
import { root, said } from './api';
import { IconOf, MarkOf } from './Marks';
import { followPrinting } from './part/print';
import { Menu } from './parts/Menu';
import { Tips } from './parts/Tips';
import type { MenuItem, Panel } from './protocol';
import { isEnded, subscribe } from './session';

const THEMES = { auto: 'Auto', light: 'Light', dark: 'Dark' } as const;
type Theme = keyof typeof THEMES;

interface Around {
  panel: Panel;
  path: string;
  leave: () => Promise<void>;
}

/** What stands around every screen: the panel's name, the menu, and who this is. */
export function Frame({ children, ...around }: Around & { children: ReactNode }) {
  const drawer = useRef<HTMLDialogElement>(null);
  const [open, setOpen] = useState(false);
  useEffect(() => {
    if (open) drawer.current?.showModal();
  }, [open]);
  // A choice in the drawer has been made, and there is no drawer where there is room for the menu.
  // It closes too when a session ends: unseen it would still hold the focus.
  const isOut = useSyncExternalStore(subscribe, isEnded);
  useEffect(() => drawer.current?.close(), [around.path, isOut]);
  useEffect(() => {
    const wide = matchMedia('(min-width: 861px)');
    const close = () => drawer.current?.close();
    wide.addEventListener('change', close);
    return () => wide.removeEventListener('change', close);
  }, []);
  useEffect(followPrinting, []);
  useEffect(() => {
    const search = (event: KeyboardEvent) => {
      if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey || event.defaultPrevented) return;
      if (event.target instanceof Element && event.target.closest('input, textarea, select, dialog, [contenteditable]') !== null) return;
      const field = [...document.querySelectorAll<HTMLInputElement>('main .search input')].find((input) => input.checkVisibility());
      if (field === undefined) return;
      event.preventDefault();
      field.focus();
      field.select();
    };
    document.addEventListener('keydown', search);
    return () => document.removeEventListener('keydown', search);
  }, []);
  return (
    <>
      <a
        className="skip button"
        href="#main"
        onClick={(event) => {
          event.preventDefault();
          document.getElementById('main')?.focus();
        }}
      >
        Skip to the content
      </a>
      <header className="top">
        <button type="button" className="plain" aria-label="Menu" aria-haspopup="dialog" onClick={() => setOpen(true)}>
          <MarkOf mark="menu" />
        </button>
        <a className="name" {...linkTo('/')}>
          {around.panel.name}
        </a>
      </header>
      <header className="side fixed">
        <Side {...around} />
      </header>
      <dialog ref={drawer} className="drawer" aria-label="Menu" onClose={() => setOpen(false)} onClick={(event) => event.target === drawer.current && drawer.current.close()}>
        {open && (
          <div className="side">
            <Side {...around} />
            <button type="button" className="plain" aria-label="Close the menu" onClick={() => drawer.current?.close()}>
              <MarkOf mark="close" />
            </button>
          </div>
        )}
      </dialog>
      <main id="main" tabIndex={-1}>
        {children}
      </main>
      <Corner />
      <Tips />
    </>
  );
}

function Side({ panel, path, leave }: Around) {
  return (
    <>
      <a className="name" {...linkTo('/')}>
        <Sign />
        {panel.name}
      </a>
      <nav aria-label="Menu">
        {grouped(panel.menu).map(({ group, items }) => (
          <div key={group ?? ''} role="group" aria-label={group}>
            {group !== undefined && <h2>{group}</h2>}
            <ul>
              {items.map((item) => (
                <li key={item.to}>
                  <a {...linkTo(item.to)} {...(isAt(path, item.to) ? { 'aria-current': 'page' } : {})}>
                    {item.mark === undefined ? <MarkOf mark="dot" /> : <IconOf name={item.mark} />}
                    <span>{item.label}</span>
                    {item.badge !== undefined && <span className="count">{item.badge}</span>}
                  </a>
                </li>
              ))}
            </ul>
          </div>
        ))}
      </nav>
      <Who name={panel.person.name} leave={leave} />
    </>
  );
}

/** The items of a group stand together where its first one is. */
export function grouped(menu: MenuItem[]): { group: string | undefined; items: MenuItem[] }[] {
  const groups = new Map<string | undefined, MenuItem[]>();
  for (const item of menu) groups.set(item.group, [...(groups.get(item.group) ?? []), item]);
  return [...groups].map(([group, items]) => ({ group, items }));
}

/** A row's page is under its resource, and so is a form for a new one. */
const isAt = (path: string, to: string): boolean => path === to || path.startsWith(`${to}/`);

function Who({ name, leave }: { name: string; leave: () => Promise<void> }) {
  const [error, setError] = useState<string | null>(null);
  return (
    <div className="who">
      <Menu
        className=""
        label="You"
        button={
          <>
            <span className="initial" aria-hidden="true">
              {[...name][0]?.toUpperCase()}
            </span>
            <span>{name}</span>
            <MarkOf mark="more" />
          </>
        }
      >
        <Themes />
        {error !== null && (
          <p className="note red" role="alert">
            You are still signed in. {error}
          </p>
        )}
        <button
          type="button"
          className="choice"
          onClick={() => {
            setError(null);
            leaving(() => {
              leave().catch((failure: unknown) => setError(said(failure)));
            });
          }}
        >
          <MarkOf mark="out" />
          Sign out
        </button>
      </Menu>
    </div>
  );
}

/** The choice is kept in a cookie, so that PHP can draw the page in it from the start. */
function Themes() {
  // The menu may be drawn twice, in the drawer too, and each has its own choice.
  const group = useId();
  const [theme, setTheme] = useState<Theme>(() => {
    const now = document.documentElement.dataset.theme;
    return now === 'light' || now === 'dark' ? now : 'auto';
  });
  const choose = (next: Theme) => {
    document.documentElement.dataset.theme = next;
    document.cookie = `deck_theme=${next}; path=${root()}; max-age=31536000; samesite=lax`;
    setTheme(next);
  };
  return (
    <div role="radiogroup" aria-label="Theme">
      <p className="title" aria-hidden="true">
        Theme
      </p>
      <div className="pick">
        {Object.entries(THEMES).map(([name, label]) => (
          <label key={name}>
            <input type="radio" name={group} checked={name === theme} onChange={() => choose(name as Theme)} />
            <span>{label}</span>
          </label>
        ))}
      </div>
    </div>
  );
}

/** Deck's own sign: two cards, one before the other. */
export function Sign() {
  return (
    <svg className="sign" viewBox="0 0 26 26" aria-hidden="true">
      <rect width="26" height="26" fill="#f7a61b" />
      <path d="M10.5 6.5h8.5v10.5" fill="none" stroke="#1f1300" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
      <rect x="6.5" y="9.5" width="9.5" height="10.5" rx="1.5" fill="#1f1300" />
    </svg>
  );
}
