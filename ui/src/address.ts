import { useSyncExternalStore, type MouseEvent } from 'react';
import { root } from './api';

const listeners = new Set<() => void>();
const tell = () => listeners.forEach((listener) => listener());

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  window.addEventListener('popstate', listener);
  return () => {
    listeners.delete(listener);
    window.removeEventListener('popstate', listener);
  };
}

/** The screen's address beneath the panel's own: "/r/players/1", or "/" for none. */
export const useAddress = (): string =>
  useSyncExternalStore(subscribe, () => `/${location.pathname.slice(root().length)}`);

/** A screen's address in the browser. */
export const href = (to: string): string => root() + to.replace(/^\//, '');

export function go(to: string, replace = false): void {
  history[replace ? 'replaceState' : 'pushState'](null, '', href(to));
  if (!replace) window.scrollTo(0, 0);
  tell();
}

/** What a link to a screen needs. A click that asks for a new tab is the browser's. */
export const linkTo = (to: string) => ({
  href: href(to),
  onClick: (event: MouseEvent) => {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    go(to);
  },
});
