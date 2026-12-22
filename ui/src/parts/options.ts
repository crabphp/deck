import { useEffect, useState } from 'react';
import { ask, said } from '../api';
import type { Option, Options } from '../protocol';

const PAUSE = 200;

/** What is offered for some words, and whether it is still what was offered for the words before. */
export interface Offered {
  options: Option[];
  old: boolean;
  error: string | null;
  again: () => void;
}

/**
 * Asks the server what there is for the words that are typed. Only the last answer counts.
 *
 * @param whose Says for which field or filter it is asked. Null asks nothing.
 */
export function useSearched(whose: string | null, open: boolean, text: string): Offered {
  const [answer, setAnswer] = useState<{ q: string; options: Option[] } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [tries, setTries] = useState(0);
  const q = text.trim();
  useEffect(() => {
    if (whose === null || !open) return;
    const asking = new AbortController();
    const timer = setTimeout(
      () => {
        setError(null);
        ask<Options>(`/options?${whose}&${new URLSearchParams({ q })}`, { signal: asking.signal }).then(
          ({ options }) => asking.signal.aborted || setAnswer({ q, options }),
          (failure: unknown) => asking.signal.aborted || setError(said(failure)),
        );
      },
      q === '' ? 0 : PAUSE,
    );
    return () => {
      clearTimeout(timer);
      asking.abort();
    };
  }, [whose, open, q, tries]);
  return { options: error === null ? (answer?.options ?? []) : [], old: answer?.q !== q && error === null, error, again: () => setTries(tries + 1) };
}
