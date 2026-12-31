import { useSyncExternalStore } from 'react';

/** Where a screen stands, for the bar over it: what leads to it, and what it is called itself. */
export interface Crumbs {
  trail: { label: string; to?: string }[];
  text: string;
}

let crumbs: Crumbs | null = null;
const listeners = new Set<() => void>();

export function say(next: Crumbs | null): void {
  crumbs = next;
  listeners.forEach((listener) => listener());
}

/** Null while a screen has not said it yet. */
export const useCrumbs = (): Crumbs | null =>
  useSyncExternalStore(
    (listener) => {
      listeners.add(listener);
      return () => listeners.delete(listener);
    },
    () => crumbs,
  );
