import { useSyncExternalStore } from 'react';
import { root } from '../api';

/** How someone likes the panel, kept in their browser: nothing of it is of the application's rows. */
export interface Settings {
  /** Whether the menu is only its marks. */
  slim: boolean;
  /** How high the rows of lists are. */
  density: Density;
}
export const DENSITIES = { compact: 'Compact', default: 'Default', relaxed: 'Relaxed' } as const;
export type Density = keyof typeof DENSITIES;

const START: Settings = { slim: false, density: 'default' };
const place = (): string => `deck:settings:${root()}`;
const listeners = new Set<() => void>();
let settings: Settings | undefined;

/** What is kept under a name, or what else there is when that is nothing that can be read. */
export function readKept<Kind>(name: string, or: Kind, isIt: (kept: unknown) => boolean): Kind {
  try {
    const kept: unknown = JSON.parse(localStorage.getItem(name) ?? 'null');
    return isIt(kept) ? (kept as Kind) : or;
  } catch {
    // A browser that keeps nothing, or something else under this name.
    return or;
  }
}
export function writeKept(name: string, what: unknown): void {
  try {
    localStorage.setItem(name, JSON.stringify(what));
  } catch {
    // Then it is so until the page is left.
  }
}

function now(): Settings {
  if (settings === undefined) {
    const kept = readKept<Partial<Settings>>(place(), {}, (one) => typeof one === 'object' && one !== null);
    settings = { slim: kept.slim === true, density: kept.density !== undefined && kept.density in DENSITIES ? kept.density : START.density };
  }
  return settings;
}

export function set(change: Partial<Settings>): void {
  settings = { ...now(), ...change };
  writeKept(place(), settings);
  listeners.forEach((listener) => listener());
}

export const useSettings = (): Settings =>
  useSyncExternalStore((listener) => {
    listeners.add(listener);
    return () => listeners.delete(listener);
  }, now);
