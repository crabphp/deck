import { tell } from './parts/told';
import type { ActNow, Failure, Now, Save } from './protocol';
import { ended, person } from './session';

/** An answer that is an error, or none at all. */
export class ApiError extends Error {
  /** @param status The answer's status, or 0 when nothing answered. */
  constructor(
    readonly status: number,
    message: string,
    /** What is wrong with a form, by its fields. */
    readonly fields: Record<string, string[]> = {},
    /** What fields hold that someone else changed while the form was open. */
    readonly now?: Now,
  ) {
    super(message);
  }

  /** Whether asking the same again may do better. */
  get passing(): boolean {
    return this.status === 0 || this.status === 408 || this.status === 429 || this.status >= 500;
  }
}

/** Someone else is signed in by now, so it was not done. That has been said where it was something to be done. */
export class Dropped extends ApiError {
  constructor() {
    super(409, 'This was not done, as someone else has signed in.');
  }
}

/** Whose question it is goes with it, as in another tab someone else may have signed in since. */
const asks = (who: string | null): Record<string, string> => (who === null ? {} : { 'Deck-Person': encodeURIComponent(who) });

/** Whether it is still the same person's to ask. Before anyone is known, it is for whoever signs in. */
const mustBe = (who: string | null): void => {
  if (who !== null && who !== person()) throw new Dropped();
};

export const said = (failure: unknown): string => (failure instanceof ApiError ? failure.message : 'Something went wrong.');

/** Where the panel is, with a slash at its end: "/admin/". */
export const root = (): string => new URL('.', document.baseURI).pathname;

interface Options {
  method?: 'GET' | 'POST' | 'PATCH' | 'DELETE';
  body?: unknown;
  signal?: AbortSignal;
  /** Asked by the page itself, again and again: it does not keep its person signed in. */
  isQuiet?: boolean;
  /** Whose it is, when they began it before; whoever is signed in otherwise. */
  who?: string | null;
}

/** The addresses that say themselves whether someone is signed in. */
const SESSION = '/session';

export async function ask<Answer>(path: string, options: Options = {}): Promise<Answer> {
  const { body, signal, isQuiet = false, method = body === undefined ? 'GET' : 'POST', who = person() } = options;
  for (;;) {
    if (path !== SESSION) mustBe(who);
    let response: Response;
    try {
      response = await fetch(`${root()}api${path}`, {
        method,
        headers: { Accept: 'application/json', ...(path === SESSION ? {} : asks(who)), ...(isQuiet ? { 'Deck-Again': '1' } : {}), ...(body === undefined ? {} : { 'Content-Type': 'application/json' }) },
        ...(body === undefined ? {} : { body: JSON.stringify(body) }),
        ...(signal === undefined ? {} : { signal }),
      });
    } catch {
      throw new ApiError(0, 'The server did not answer.');
    }
    if (response.status === 204) return undefined as Answer;
    if (response.status === 401 && path !== SESSION) {
      await ended();
      if (signal?.aborted === true) throw new ApiError(0, 'The question was dropped.');
      continue;
    }
    const answer: unknown = await response.json().catch(() => null);
    if (!response.ok || answer === null) {
      throw refused(response.ok ? 502 : response.status, answer);
    }
    return answer as Answer;
  }
}

function refused(status: number, answer: unknown): ApiError {
  const problem = (answer as Partial<Failure> | null)?.error;
  return new ApiError(status, problem?.message ?? 'The server gave no answer that can be read.', problem?.fields, problem?.now);
}

/** What to wait before sending something again that nobody answered, once and then again. */
const AGAIN = [800, 2500];

/** Its own for each time something is meant to be done, so that the server does it once however often it is sent. */
export const once = (): string => Array.from(crypto.getRandomValues(new Uint8Array(18)), (byte) => byte.toString(16).padStart(2, '0')).join('');

/** What was to be done was not, and its screen is gone with whom it was of: so it is said beside whatever is there now. */
const saysSo = (failure: unknown): void => {
  if (failure instanceof Dropped) tell('Something was not done: whoever had begun it is signed out.', 'bad');
};

/** Sends what changes something. When nothing answers it is sent again: with its "once" in it that is safe. */
export async function send<Answer>(path: string, method: 'POST' | 'PATCH', body: Save | ActNow): Promise<Answer> {
  const who = person();
  for (let tries = 0; ; tries++) {
    try {
      return await ask<Answer>(path, { method, body, who });
    } catch (failure) {
      saysSo(failure);
      const wait = AGAIN[tries];
      if (wait === undefined || !(failure instanceof ApiError) || failure.status !== 0) throw failure;
      await new Promise((go) => setTimeout(go, wait));
    }
  }
}

/** Asks for a file, which is kept in the browser until its person has it. */
export async function fileOf(path: string, body: unknown): Promise<Blob> {
  const who = person();
  for (;;) {
    mustBe(who);
    let response: Response;
    try {
      response = await fetch(`${root()}api${path}`, { method: 'POST', headers: { ...asks(who), 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
      if (response.ok) return await response.blob();
    } catch {
      throw new ApiError(0, 'The server did not answer.');
    }
    if (response.status !== 401) throw refused(response.status, await response.json().catch(() => null));
    await ended();
  }
}

/** Sends a file, which fetch() cannot tell the progress of. */
export async function upload<Answer>(path: string, body: FormData, options: { signal: AbortSignal; progress: (part: number) => void }): Promise<Answer> {
  const { signal, progress } = options;
  const who = person();
  for (;;) {
    const { status, answer } = await new Promise<{ status: number; answer: unknown }>((resolve, reject) => {
      const request = new XMLHttpRequest();
      const stop = () => request.abort();
      signal.addEventListener('abort', stop);
      request.open('POST', `${root()}api${path}`);
      for (const [name, value] of Object.entries({ Accept: 'application/json', ...asks(who) })) request.setRequestHeader(name, value);
      request.responseType = 'json';
      request.upload.onprogress = ({ loaded, total }) => progress(total === 0 ? 0 : loaded / total);
      request.onload = () => resolve({ status: request.status, answer: request.response });
      request.onerror = request.onabort = () => reject(new ApiError(0, 'The server did not answer.'));
      request.onloadend = () => signal.removeEventListener('abort', stop);
      request.send(body);
    });
    if (status === 401) {
      await ended();
      if (signal.aborted) throw new ApiError(0, 'The question was dropped.');
      mustBe(who);
      progress(0);
      continue;
    }
    if (status < 200 || status > 299 || answer === null) {
      throw status === 413 && answer === null ? new ApiError(413, 'The file is larger than the server takes.') : refused(status < 300 ? 502 : status, answer);
    }
    return answer as Answer;
  }
}
