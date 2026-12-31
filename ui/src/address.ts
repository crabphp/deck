import { useSyncExternalStore, type MouseEvent } from 'react';
import { root } from './api';

/**
 * What the browser's history keeps with an address and the address does not
 * say: where on the page one was, and what a list inside the page was set to.
 */
export interface Kept {
  /** How far the page was scrolled. */
  y?: number;
  /** The link one left by, to stand on it again after going back. */
  at?: string;
  /** Its place in the row of addresses, so that a step can be taken back whichever way it went. */
  i?: number;
  /** The screen one came from, when it was one of the panel's. */
  from?: string;
  /** Whether this step opened a row beside its list, so that closing it is a step back. */
  peek?: boolean;
  /** The row that was open beside the list one came from. */
  over?: string;
  /** For each list of the page, by its id ("" for the page's own), what is not in the address. */
  lists?: Record<string, KeptList>;
}

export interface KeptList {
  /** The list's query, when it is not the address's own. */
  query?: string;
  /** The pages before this one: the cursor each began at, and how many rows it had. */
  trail?: Step[];
}

export interface Step {
  after: string;
  rows: number;
}

const listeners = new Set<() => void>();
const tell = () => {
  open = { path: pathNow(), query: queryNow(), state: history.state as Kept | null };
  listeners.forEach((listener) => listener());
};

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  return () => listeners.delete(listener);
}

export const kept = (): Kept => (history.state as Kept | null) ?? {};

/** Writes what the history keeps with the address one is at. */
const keep = (change: Kept) => history.replaceState({ ...kept(), ...change }, '');

const pathNow = (): string => `/${location.pathname.slice(root().length)}`;
const queryNow = (): string => location.search.slice(1);

/**
 * While the browser takes back a step that someone has to be asked about, the
 * address is for a moment another than the screen that is still open.
 */
let standing: (Place & { step: number }) | undefined;

interface Place {
  path: string;
  query: string;
  state: Kept | null;
}

/** Where one was when it was last said that one had moved. */
let open: Place | undefined;

/** The screen's address beneath the panel's own: "/r/players/1", or "/" for none. */
const path = (): string => standing?.path ?? pathNow();
const query = (): string => standing?.query ?? queryNow();

export const usePath = (): string => useSyncExternalStore(subscribe, path);
export const useQuery = (): string => useSyncExternalStore(subscribe, query);
export const useKept = (): Kept | null => useSyncExternalStore(subscribe, () => (standing === undefined ? (history.state as Kept | null) : standing.state));

/** What a screen shows is scrolled within it, and never the window. */
export const scroller = (): HTMLElement => document.querySelector<HTMLElement>('[data-scroller]') ?? document.documentElement;

/** The row that is open beside a list. It is in the address, and never asked of the server. */
export const OPEN = 'open';
const openIn = (query: string): string => new URLSearchParams(query).get(OPEN) ?? '';
/** What would be left: a screen, with the row that is open in it. */
const shownAt = (path: string, query: string): string => `${path} ${openIn(query)}`;
const queryOf = (to: string): string => to.split('#')[0]?.split('?')[1] ?? '';

/** Where one is, with the query: what a link to this very screen says. */
export const here = (): string => path() + location.search;

/** A part of the very screen one is at: "#money". */
const whole = (to: string): string => (to.startsWith('#') ? here() + to : to);
const pathOf = (to: string): string => to.split(/[?#]/)[0] ?? '';
const anchorOf = (to: string): string | undefined => to.split('#')[1];

/** A screen's address in the browser. The panel's own has no slash at its end, as the server knows it. */
export const href = (to: string): string => to.startsWith('#') ? href(whole(to)) : (root() + to.replace(/^\/+/, '')).replace(/(.)\/$/, '$1');

/** The last address of each screen, so that the way back to a list leads to it as it was. */
const last = new Map<string, string>();
export const lastAt = (to: string): string => last.get(to) ?? to;
export const forgetAddresses = (): void => last.clear();

/** Asks whether something unsaved may be lost, and calls back when it may be. */
type Guard = (leave: () => void) => void;

/** One for each form with something unsaved: a dialog's may stand over a screen's. The last is asked first. */
let guards: Guard[] = [];
const warn = (event: BeforeUnloadEvent) => event.preventDefault();

function setGuards(next: Guard[]): void {
  guards = next;
  if (guards.length > 0) window.addEventListener('beforeunload', warn);
  else window.removeEventListener('beforeunload', warn);
}

/** Keeps the screen until its person has said that it may go. Gives what lets it go again. */
export function hold(ask: Guard): () => void {
  setGuards([...guards, ask]);
  return () => setGuards(guards.filter((guard) => guard !== ask));
}
export const isHeld = (): boolean => guards.length > 0;

/** What is unsaved belongs to something that is no more. */
export const letGo = (): void => setGuards([]);

/** Does something that would lose what is unsaved, after asking when there is any. */
export function leaving(then: () => void): void {
  const guard = guards.at(-1);
  if (guard === undefined) then();
  else
    guard(() => {
      setGuards(guards.filter((one) => one !== guard));
      leaving(then);
    });
}

export function go(where: string, options: { replace?: boolean; state?: Kept } = {}): void {
  const { replace = false, state = {} } = options;
  const to = whole(where);
  const from = path();
  if (isHeld() && shownAt(pathOf(to), queryOf(to)) !== shownAt(from, query())) {
    leaving(() => go(to, options));
    return;
  }
  const { i = 0, from: origin } = kept();
  if (replace) history.replaceState({ ...state, i, ...(origin === undefined ? {} : { from: origin }) }, '', href(to));
  else {
    restoring?.();
    const link = document.activeElement?.closest('a')?.id;
    const over = openIn(queryNow());
    keep({ y: scroller().scrollTop, ...(link ? { at: link } : {}) });
    history.pushState({ ...state, i: (at = i + 1), from, ...(over === '' ? {} : { over: `${from}/${encodeURIComponent(over)}` }) }, '', href(to));
  }
  last.set(path(), here());
  tell();
  const anchor = anchorOf(to);
  if (anchor !== undefined) bring(anchor);
}

/** Leaves a screen that is over, such as a form, for where one came from. */
export function goBack(or: string): void {
  if (kept().from === undefined) go(or, { replace: true });
  else history.back();
}

/** Goes on from a screen that is over. It is no step to go back to, and neither is the next one twice. */
export function goOn(to: string): void {
  // A row that was open beside its list is found there again, as it is now.
  if ([kept().from, kept().over].includes(pathOf(to)) && anchorOf(to) === undefined) history.back();
  else go(to, { replace: true });
}

/** Another setting of a list, in the same entry of the history. */
export function amend(change: Kept): void {
  keep(change);
  tell();
}

let restoring: (() => void) | undefined;

/** Where in the row of addresses one is, as it was before the browser moved. */
let at = 0;

/**
 * After going back the page is as long as before only when its parts have
 * come, so it is moved again each time it grows, until it is where it was or
 * the person moves it.
 */
function restore({ y = 0, at }: Kept): void {
  hover(() => {
    scroller().scrollTop = y;
    const link = at === undefined ? null : document.getElementById(at);
    if (link !== null && (document.activeElement === document.body || document.activeElement?.tagName === 'H1')) {
      link.focus({ preventScroll: true });
    }
    return Math.abs(scroller().scrollTop - y) < 2 && (at === undefined || link !== null);
  });
}

/**
 * Goes to a part of a screen by its name. The parts above it, and it itself,
 * may still be on their way: it is held at the top of the window while they come.
 */
function bring(anchor: string): void {
  let name = anchor;
  try {
    name = decodeURIComponent(anchor);
  } catch {
    // Written by hand, and taken as it is.
  }
  let isThere = false;
  hover(() => {
    const part = document.querySelector<HTMLElement>(`[data-anchor="${CSS.escape(name)}"]`);
    if (part === null) return false;
    part.scrollIntoView({ block: 'start' });
    if (!isThere) {
      isThere = true;
      part.focus({ preventScroll: true });
      // It says for a moment which it is, as the last ones of a page cannot be at the top.
      part.classList.add('came');
      setTimeout(() => part.classList.remove('came'), 1600);
    }
    return false;
  });
}

/** @param move Says whether it is where it is to be. */
function hover(move: () => boolean): void {
  restoring?.();
  const watch = setInterval(() => {
    if (move()) stop();
  }, 40);
  const people = ['wheel', 'touchstart', 'keydown', 'pointerdown'] as const;
  const stop = () => {
    clearInterval(watch);
    clearTimeout(end);
    people.forEach((event) => window.removeEventListener(event, stop));
    restoring = undefined;
  };
  const end = setTimeout(stop, 5000);
  people.forEach((event) => window.addEventListener(event, stop, { passive: true }));
  restoring = stop;
}

/** Listens to the browser's own ways of moving. Called once. */
export function follow(): void {
  history.scrollRestoration = 'manual';
  last.set(path(), here());
  if (kept().i === undefined) keep({ i: 0 });
  at = kept().i ?? 0;
  tell();
  window.addEventListener('popstate', () => {
    // An anchor written into the address by hand is a step that the browser took by itself.
    const isNew = history.state === null && location.hash.length > 1;
    if (isNew) keep({ i: at + 1 });
    const { i = 0 } = kept();
    if (standing !== undefined) {
      // The step has been taken back, and now it can be asked about.
      const { step } = standing;
      standing = undefined;
      leaving(() => history.go(step));
      return;
    }
    if (isHeld() && open !== undefined && shownAt(pathNow(), queryNow()) !== shownAt(open.path, open.query) && i !== at) {
      standing = { ...open, step: i - at };
      history.go(at - i);
      return;
    }
    at = i;
    last.set(path(), here());
    tell();
    if (isNew) bring(location.hash.slice(1));
    else restore(kept());
  });
  // Leaving by the back button or by loading again gives no time to write where one is, so it is written after each move.
  let timer: ReturnType<typeof setTimeout> | undefined;
  document.addEventListener(
    'scroll',
    ({ target }) => {
      const on = scroller();
      if (target !== on) return;
      clearTimeout(timer);
      if (restoring === undefined) timer = setTimeout(() => on.isConnected && keep({ y: on.scrollTop }), 120);
    },
    { passive: true, capture: true },
  );
  if (kept().y !== undefined) restore(kept());
  else if (location.hash.length > 1) bring(location.hash.slice(1));
}

/** What a link to a screen needs. A click that asks for a new tab is the browser's. */
export const linkTo = (to: string) => ({
  href: href(to),
  onClick: (event: MouseEvent) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    go(to);
  },
});
