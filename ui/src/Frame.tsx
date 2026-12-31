import { useEffect, useRef, useState, useSyncExternalStore, type ReactNode } from 'react';
import { Corner } from './act/Corner';
import { leaving, linkTo } from './address';
import { said } from './api';
import { IconOf, MarkOf } from './Marks';
import { Palette, type Command } from './Palette';
import { followPrinting } from './part/print';
import { useCrumbs } from './parts/crumbs';
import { Dialog } from './parts/Dialog';
import { isTaken, MOD } from './parts/keys';
import { Menu } from './parts/Menu';
import { usePhone } from './parts/narrow';
import { set, useSettings } from './parts/settings';
import { choose, THEMES, turnTheme, useDark, useTheme, type Theme } from './parts/theme';
import { Tips } from './parts/Tips';
import type { MenuItem, Panel } from './protocol';
import { isEnded, subscribe } from './session';

interface Around {
  panel: Panel;
  path: string;
  leave: () => Promise<void>;
}

/** What lies over the panel: one at a time. */
type Over = 'palette' | 'keys' | 'menu' | null;

/** How many screens stand at the bottom of a phone, beside the menu with all of them. */
const TABS = 4;

/** What stands around every screen: the menu, and the bar with where one is and the search over everything. */
export function Frame({ children, ...around }: Around & { children: ReactNode }) {
  const { panel, path } = around;
  const isPhone = usePhone();
  const { slim } = useSettings();
  const [over, setOver] = useState<Over>(null);
  // Unseen, something that lies over the panel would still hold the focus when a session ends.
  const isOut = useSyncExternalStore(subscribe, isEnded);
  useEffect(() => setOver(null), [path, isOut, isPhone]);
  useEffect(followPrinting, []);
  useEffect(() => {
    const keys = (event: KeyboardEvent) => {
      if ((event.ctrlKey || event.metaKey) && !event.shiftKey && !event.altKey && event.key.toLowerCase() === 'k') {
        // One thing that waits for an answer is not covered by another.
        const isOver = document.querySelector('dialog[open]:not(.palette)') !== null;
        event.preventDefault();
        if (!isOver && !isEnded()) setOver((now) => (now === 'palette' ? null : 'palette'));
        return;
      }
      if (event.ctrlKey || event.metaKey || event.altKey || isTaken(event) || isEnded()) return;
      if (event.key === '/') {
        const field = [...document.querySelectorAll<HTMLInputElement>('main .search input')].find((input) => input.checkVisibility());
        if (field === undefined) return;
        event.preventDefault();
        field.focus();
        field.select();
      } else if (event.key === '[') set({ slim: !document.querySelector('.app')?.classList.contains('slim') });
      else if (event.key === '?') setOver('keys');
    };
    document.addEventListener('keydown', keys);
    return () => document.removeEventListener('keydown', keys);
  }, []);
  const isDark = useDark();
  const commands: Command[] = [
    { label: `Use ${isDark ? 'light' : 'dark'} theme`, mark: isDark ? 'sun' : 'moon', run: turnTheme },
    ...(isPhone
      ? []
      : ([
          { label: `${slim ? 'Expand' : 'Collapse'} sidebar`, mark: 'side', run: () => set({ slim: !slim }) },
          { label: 'Keyboard shortcuts', mark: 'keyboard', run: () => setOver('keys') },
        ] satisfies Command[])),
  ];
  return (
    <div className={`app ${slim && !isPhone ? 'slim' : ''}`}>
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
      {!isPhone && (
        <header className="side">
          <Side {...around} isSlim={slim} keys={() => setOver('keys')} />
        </header>
      )}
      <div className="shell">
        <Top panel={panel} path={path} isPhone={isPhone} isSlim={slim} search={() => setOver('palette')} />
        <main id="main" tabIndex={-1}>
          {children}
        </main>
      </div>
      {isPhone && (
        <nav className="tabbar" aria-label="Main">
          {panel.menu.slice(0, TABS).map((item) => (
            <a key={item.to} {...linkTo(item.to)} {...(isAt(path, item.to) ? { 'aria-current': 'page' } : {})}>
              <MenuMark item={item} />
              <span>{item.label}</span>
            </a>
          ))}
          <button type="button" aria-haspopup="dialog" onClick={() => setOver('menu')}>
            <MarkOf mark="menu" />
            <span>Menu</span>
          </button>
        </nav>
      )}
      {over === 'palette' && <Palette panel={panel} commands={commands} close={() => setOver(null)} />}
      {over === 'keys' && <Keys close={() => setOver(null)} />}
      {over === 'menu' && (
        <Dialog title={panel.name} className="sheet" close={() => setOver(null)}>
          <div className="side all">
            <Items panel={panel} path={path} />
            <Account name={panel.person.name} leave={around.leave} />
          </div>
        </Dialog>
      )}
      <Corner />
      <Tips />
    </div>
  );
}

function Side({ panel, path, leave, isSlim, keys }: Around & { isSlim: boolean; keys: () => void }) {
  const { name, picture } = panel.person;
  return (
    <>
      <a className="name" {...linkTo('/')} {...(isSlim ? { 'aria-label': panel.name, 'data-tip': panel.name } : {})}>
        <Sign />
        <span>{panel.name}</span>
      </a>
      <Items panel={panel} path={path} isSlim={isSlim} />
      <div className="who">
        <Menu
          className=""
          label="You"
          button={
            <>
              {picture === undefined ? (
                <span className="initial" aria-hidden="true">
                  {[...name][0]?.toUpperCase()}
                </span>
              ) : (
                <img className="face" src={picture} alt="" />
              )}
              <span>{name}</span>
              <MarkOf mark="chevron" />
            </>
          }
        >
          <Account name={name} leave={leave} keys={keys} />
        </Menu>
      </div>
    </>
  );
}

const MenuMark = ({ item }: { item: MenuItem }) => (item.mark === undefined ? <MarkOf mark="dot" /> : <IconOf name={item.mark} />);

function Items({ panel, path, isSlim = false }: { panel: Panel; path: string; isSlim?: boolean }) {
  return (
    <nav aria-label="Menu">
      {grouped(panel.menu).map(({ group, items }) => (
        <div key={group ?? items[0]?.to} role="group" aria-label={group}>
          {group !== undefined && <h2>{group}</h2>}
          <ul>
            {items.map((item) => (
              <li key={item.to}>
                <a {...linkTo(item.to)} {...(isAt(path, item.to) ? { 'aria-current': 'page' } : {})} {...(isSlim ? { 'data-tip': item.label } : {})}>
                  <MenuMark item={item} />
                  <span>{item.label}</span>
                  {item.badge !== undefined && <span className="count">{item.badge}</span>}
                </a>
              </li>
            ))}
          </ul>
        </div>
      ))}
    </nav>
  );
}

/** The items of a group stand together where its first one is. */
export function grouped(menu: MenuItem[]): { group: string | undefined; items: MenuItem[] }[] {
  const groups = new Map<string, { group: string | undefined; items: MenuItem[] }>();
  for (const item of menu) {
    // One without a group is by itself, and keeps its place among the groups.
    const name = item.group ?? ` ${item.to}`;
    const before = groups.get(name);
    if (before === undefined) groups.set(name, { group: item.group, items: [item] });
    else before.items.push(item);
  }
  return [...groups.values()];
}

/** A row's page is under its resource, and so is a form for a new one. */
const isAt = (path: string, to: string): boolean => path === to || path.startsWith(`${to}/`);

/** The bar over a screen: where one is, and the way to anywhere else. */
function Top({ panel, path, isPhone, isSlim, search }: { panel: Panel; path: string; isPhone: boolean; isSlim: boolean; search: () => void }) {
  const said = useCrumbs();
  const isDark = useDark();
  const item = panel.menu.find(({ to }) => isAt(path, to));
  // Until the screen has said it, it is as far as the menu knows.
  const { trail, text } = said ?? { trail: path === item?.to || item === undefined ? [] : [{ label: item.label, to: item.to }], text: path === item?.to ? item.label : '' };
  const isRoot = item !== undefined && path === item.to;
  const all = isRoot && item.group !== undefined ? [{ label: item.group }, ...trail] : trail;
  const back = isRoot ? undefined : trail.findLast(({ to }) => to !== undefined);
  return (
    <header className="top">
      {isPhone ? (
        back?.to !== undefined && (
          <a className="plain back" {...linkTo(back.to)} aria-label={`Back to ${back.label}`}>
            <MarkOf mark="back" />
          </a>
        )
      ) : (
        <button type="button" className="plain" aria-label={`${isSlim ? 'Expand' : 'Collapse'} sidebar`} data-tip={`${isSlim ? 'Expand' : 'Collapse'} sidebar  [`} onClick={() => set({ slim: !isSlim })}>
          <MarkOf mark="side" />
        </button>
      )}
      <nav className="crumbs" aria-label="Breadcrumb">
        <ol>
          {!isPhone &&
            all.map(({ label, to }, index) => (
              <li key={index}>
                {to === undefined ? <span>{label}</span> : <a {...linkTo(to)}>{label}</a>}
                <MarkOf mark="forward" />
              </li>
            ))}
          <li>
            <span {...(text === '' ? {} : { 'aria-current': 'page' })}>{text}</span>
          </li>
        </ol>
      </nav>
      {isPhone ? (
        <button type="button" className="plain" aria-label="Search everything" onClick={search}>
          <MarkOf mark="search" />
        </button>
      ) : (
        <>
          <button type="button" className="seek" aria-keyshortcuts="Control+K Meta+K" onClick={search}>
            <MarkOf mark="search" />
            <span>Search everything</span>
            <kbd aria-hidden="true">{MOD} K</kbd>
          </button>
          <button type="button" className="plain" aria-label={`Use ${isDark ? 'light' : 'dark'} theme`} data-tip={`Use ${isDark ? 'light' : 'dark'} theme`} onClick={turnTheme}>
            <MarkOf mark={isDark ? 'sun' : 'moon'} />
          </button>
        </>
      )}
      {/* What a screen's head can do stands here on a phone. */}
      <div id="top-acts" className="acts" />
    </header>
  );
}

function Account({ name, leave, keys }: { name: string; leave: () => Promise<void>; keys?: () => void }) {
  const [error, setError] = useState<string | null>(null);
  return (
    <div className="account">
      <p className="title">{keys === undefined ? `Signed in as ${name}` : 'Theme'}</p>
      <Themes />
      {error !== null && (
        <p className="note red" role="alert">
          You are still signed in. {error}
        </p>
      )}
      {keys !== undefined && (
        <button type="button" className="choice" onClick={keys}>
          <MarkOf mark="keyboard" />
          Keyboard shortcuts
          <kbd aria-hidden="true">?</kbd>
        </button>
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
    </div>
  );
}

const MARKS = { light: 'sun', dark: 'moon', auto: 'system' } as const;

function Themes() {
  const theme = useTheme();
  return (
    <div role="group" aria-label="Theme" className="segments">
      {(Object.keys(THEMES) as Theme[]).map((name) => (
        <button key={name} type="button" aria-pressed={name === theme} onClick={() => choose(name)}>
          <MarkOf mark={MARKS[name]} />
          {THEMES[name]}
        </button>
      ))}
    </div>
  );
}

const SHORTCUTS: [string, ...string[]][] = [
  ['Search everything', MOD, 'K'],
  ['Search the list', '/'],
  ['Next or previous row', 'J', 'K'],
  ['Open the row', 'Enter'],
  ['Edit the row', 'E'],
  ['Choose the row', 'X'],
  ['Close what is open', 'Esc'],
  ['Collapse the sidebar', '['],
  ['Save the form', MOD, 'S'],
  ['Send what is written', MOD, 'Enter'],
];

function Keys({ close }: { close: () => void }) {
  const first = useRef<HTMLButtonElement>(null);
  return (
    <Dialog title="Keyboard shortcuts" close={close}>
      <dl className="shortcuts">
        {SHORTCUTS.map(([what, ...keys]) => (
          <div key={what}>
            <dt>{what}</dt>
            <dd>
              {keys.map((key) => (
                <kbd key={key}>{key}</kbd>
              ))}
            </dd>
          </div>
        ))}
      </dl>
      <div className="answers">
        <button ref={first} type="button" className="button" data-first onClick={close}>
          Close
        </button>
      </div>
    </Dialog>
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
