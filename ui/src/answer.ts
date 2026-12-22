import { useEffect, useState } from 'react';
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
  const question = `${tries} ${path}`;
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
