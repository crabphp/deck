import { useEffect, useRef, useState, type ReactNode } from 'react';
import { linkTo } from './address';
import type { Panel } from './protocol';
import { root } from './api';

const THEMES = ['auto', 'light', 'dark'] as const;
type Theme = (typeof THEMES)[number];

/** What stands around every screen: the panel's name, who this is, and the menu. */
export function Frame({ panel, address, children }: { panel: Panel; address: string; children: ReactNode }) {
  return (
    <div className="shell wide">
      <a className="skip-link" href={`${location.pathname}#main`}>
        Skip to the content
      </a>
      <header className="site-header">
        <a className="wordmark" {...linkTo('/')}>
          {panel.name}
        </a>
        <div className="toolbar">
          <span className="muted">{panel.person.name}</span>
          <ThemeSwitch />
        </div>
      </header>
      <Menu panel={panel} address={address} />
      <main id="main" className="shell-main" tabIndex={-1}>
        {children}
      </main>
    </div>
  );
}

function Menu({ panel, address }: { panel: Panel; address: string }) {
  const menu = useRef<HTMLDetailsElement>(null);
  // Beside the content it is always open; above it, on a small screen, it is closed until asked for and after a choice.
  useEffect(() => {
    const small = matchMedia('(max-width: 860px)');
    const fit = () => {
      if (menu.current !== null) menu.current.open = !small.matches;
    };
    fit();
    small.addEventListener('change', fit);
    return () => small.removeEventListener('change', fit);
  }, [address]);
  return (
    <details className="shell-nav" ref={menu}>
      <summary>Menu</summary>
      <nav className="nav-list" aria-label="Menu">
        <ul>
          {panel.menu.map((item) => (
            <li key={item.to}>
              <a {...linkTo(item.to)} {...(isAt(address, item.to) ? { 'aria-current': 'page' } : {})}>
                <span>{item.label}</span>
              </a>
            </li>
          ))}
        </ul>
      </nav>
    </details>
  );
}

/** A row's page is under its resource, and so is a form for a new one. */
const isAt = (address: string, to: string): boolean => address === to || address.startsWith(`${to}/`);

/** The choice is kept in a cookie, so that PHP can draw the page in it from the start. */
function ThemeSwitch() {
  const [theme, setTheme] = useState<Theme>(
    () => THEMES.find((name) => name === document.documentElement.dataset.theme) ?? 'auto',
  );
  const choose = (next: Theme) => {
    document.documentElement.dataset.theme = next;
    document.cookie = `deck_theme=${next}; path=${root()}; max-age=31536000; samesite=lax`;
    setTheme(next);
  };
  return (
    <div className="button-group" role="group" aria-label="Theme">
      {THEMES.map((name) => (
        <button key={name} type="button" aria-pressed={name === theme} onClick={() => choose(name)}>
          {name === 'auto' ? 'Auto' : name === 'light' ? 'Light' : 'Dark'}
        </button>
      ))}
    </div>
  );
}
