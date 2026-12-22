import { useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { ApiError, ask, said } from './api';

/** The last answers, so that going back shows at once what was there while it is asked for again. */
const known = new Map<string, unknown>();
const MOST = 60;

function remember(path: string, answer: unknown): void {
  known.delete(path);
  known.set(path, answer);
  const oldest = known.keys().next().value;
  if (known.size > MOST && oldest !== undefined) known.delete(oldest);
}

/** What one person was shown is not for the next. */
export const forgetAnswers = (): void => known.clear();

/** Counts what was done through the panel. After each, whatever is seen is asked for again. */
let version = 0;
const listeners = new Set<() => void>();
const subscribe = (listener: () => void): (() => void) => {
  listeners.add(listener);
  return () => listeners.delete(listener);
};
export const useVersion = (): number => useSyncExternalStore(subscribe, () => version);

/** Something has changed: what is known is old, and what is seen stays only until it is there anew. */
export function askAllAgain(): void {
  known.clear();
  version++;
  listeners.forEach((listener) => listener());
}

export interface Asked<Answer> {
  /** The answer to this question, or while it is on its way the one before. */
  answer: Answer | null;
  /** Whether the answer is still that of the question before. */
  old: boolean;
  busy: boolean;
  error: { status: number; message: string } | null;
  again: () => void;
}

/**
 * Asks the server, and again when the question changes. Only the answer to
 * the last question counts.
 *
 * @param path Null asks nothing yet.
 * @param fresh Says of an answer that it must not be shown a second time, such as a form that would be written in twice.
 */
export function useAnswer<Answer>(path: string | null, fresh?: (answer: Answer) => boolean): Asked<Answer> {
  const [held, hold] = useState<{ path: string; answer: Answer } | null>(null);
  const [failed, fail] = useState<{ path: string; status: number; message: string } | null>(null);
  const [done, finish] = useState<string | null>(null);
  const [tries, setTries] = useState(0);
  const now = useVersion();
  const asked = useRef(now);
  // A form that is open is its person's now, and is never asked for behind their back.
  if (held === null || held.path !== path || fresh?.(held.answer) !== true) asked.current = now;
  const question = `${tries} ${asked.current} ${path}`;
  useEffect(() => {
    if (path === null) return;
    const asking = new AbortController();
    ask<Answer>(path, { signal: asking.signal }).then(
      (answer) => {
        if (asking.signal.aborted) return;
        if (fresh?.(answer) !== true) remember(path, answer);
        hold({ path, answer });
        fail(null);
        finish(question);
      },
      (failure: unknown) => {
        if (asking.signal.aborted) return;
        known.delete(path);
        fail({ path, status: failure instanceof ApiError ? failure.status : 0, message: said(failure) });
        finish(question);
      },
    );
    return () => asking.abort();
    // What `fresh` says is a matter of the answer alone, so a new function is no new question.
  }, [path, question]);
  const before = path === null ? undefined : (known.get(path) as Answer | undefined);
  const current = held !== null && held.path === path ? held.answer : before;
  return {
    answer: current ?? held?.answer ?? null,
    old: current === undefined,
    busy: path !== null && done !== question,
    error: failed !== null && failed.path === path && done === question ? failed : null,
    again: () => setTries(tries + 1),
  };
}
