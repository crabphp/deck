import { askAllAgain } from '../answer';
import { ApiError, ask, root, said } from '../api';
import type { Run } from '../protocol';

/** An action that goes on after its answer, as far as is known. */
export interface Going {
  id: string;
  run: Run | null;
  /** Why it is not known how far it is. */
  error: string | null;
}

/** How long between two questions. One that takes long is asked about less often. */
const SOON = 700;
const LATER = 2500;
const QUESTIONS = 40;

const place = (): string => `deck:runs:${root()}`;
let all: Going[] = [];
const listeners = new Set<() => void>();
const timers = new Map<string, ReturnType<typeof setTimeout>>();

function show(next: Going[]): void {
  all = next;
  try {
    // Loading the page again does not lose sight of them.
    sessionStorage.setItem(place(), JSON.stringify(all.map(({ id }) => id)));
  } catch {
    // A browser that keeps nothing: then they are seen until the page is left.
  }
  listeners.forEach((listener) => listener());
}

export const runs = {
  subscribe: (listener: () => void): (() => void) => {
    listeners.add(listener);
    return () => listeners.delete(listener);
  },
  snapshot: (): Going[] => all,
};

export function follow(id: string): void {
  if (all.some((one) => one.id === id)) return;
  show([...all, { id, run: null, error: null }]);
  void look(id, 0);
}

/** Those that went on when the page was left. */
export function followAgain(): void {
  try {
    const ids: unknown = JSON.parse(sessionStorage.getItem(place()) ?? '[]');
    if (Array.isArray(ids)) ids.filter((id) => typeof id === 'string').forEach(follow);
  } catch {
    // Something else under this name.
  }
}

/** Lets it go from sight. It goes on all the same. */
export function unfollow(id: string): void {
  clearTimeout(timers.get(id));
  timers.delete(id);
  show(all.filter((one) => one.id !== id));
}
export const unfollowAll = (): void => all.forEach(({ id }) => unfollow(id));

async function look(id: string, count: number): Promise<void> {
  const put = (change: Partial<Going>) => show(all.map((one) => (one.id === id ? { ...one, ...change } : one)));
  const isFollowed = () => all.some((one) => one.id === id);
  try {
    const run = await ask<Run>(`/runs/${encodeURIComponent(id)}`);
    if (!isFollowed()) return;
    put({ run, error: null });
    if (run.ended) {
      askAllAgain();
      return;
    }
  } catch (failure) {
    if (!isFollowed()) return;
    if (failure instanceof ApiError && !failure.passing) {
      // It is nobody's any more, such as one of long ago.
      if (failure.status === 404) unfollow(id);
      else put({ error: said(failure) });
      return;
    }
    put({ error: said(failure) });
  }
  timers.set(
    id,
    setTimeout(() => void look(id, count + 1), count < QUESTIONS ? SOON : LATER),
  );
}
