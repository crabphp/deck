import { useSyncExternalStore } from 'react';
import { root } from '../api';

export const THEMES = { light: 'Light', dark: 'Dark', auto: 'System' } as const;
export type Theme = keyof typeof THEMES;

const dark = matchMedia('(prefers-color-scheme: dark)');
const listeners = new Set<() => void>();
const tell = () => listeners.forEach((listener) => listener());

const chosen = (): Theme => {
  const now = document.documentElement.dataset.theme;
  return now === 'light' || now === 'dark' ? now : 'auto';
};
const isDark = (): boolean => (chosen() === 'auto' ? dark.matches : chosen() === 'dark');

/** The choice is kept in a cookie, so that PHP can draw the page in it from the start. */
export function choose(next: Theme): void {
  document.documentElement.dataset.theme = next;
  document.cookie = `deck_theme=${next}; path=${root()}; max-age=31536000; samesite=lax`;
  tell();
}
export const turnTheme = (): void => choose(isDark() ? 'light' : 'dark');

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  dark.addEventListener('change', listener);
  return () => {
    listeners.delete(listener);
    dark.removeEventListener('change', listener);
  };
}
export const useTheme = (): Theme => useSyncExternalStore(subscribe, chosen);
export const useDark = (): boolean => useSyncExternalStore(subscribe, isDark);
