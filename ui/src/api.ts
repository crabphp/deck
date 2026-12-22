import type { Failure } from './protocol';
import { ended } from './session';

/** An answer that is an error, or none at all. */
export class ApiError extends Error {
  /** @param status The answer's status, or 0 when nothing answered. */
  constructor(
    readonly status: number,
    message: string,
  ) {
    super(message);
  }

  /** Whether asking the same again may do better. */
  get passing(): boolean {
    return this.status === 0 || this.status === 408 || this.status === 429 || this.status >= 500;
  }
}

export const said = (failure: unknown): string => (failure instanceof ApiError ? failure.message : 'Something went wrong.');

/** Where the panel is, with a slash at its end: "/admin/". */
export const root = (): string => new URL('.', document.baseURI).pathname;

interface Options {
  method?: 'GET' | 'POST' | 'DELETE';
  body?: unknown;
  signal?: AbortSignal;
}

/** The addresses that say themselves whether someone is signed in. */
const SESSION = '/session';

export async function ask<Answer>(path: string, options: Options = {}): Promise<Answer> {
  const { body, signal, method = body === undefined ? 'GET' : 'POST' } = options;
  for (;;) {
    let response: Response;
    try {
      response = await fetch(`${root()}api${path}`, {
        method,
        headers: { Accept: 'application/json', ...(body === undefined ? {} : { 'Content-Type': 'application/json' }) },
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
      const message = (answer as Partial<Failure> | null)?.error?.message;
      throw new ApiError(response.ok ? 502 : response.status, message ?? 'The server gave no answer that can be read.');
    }
    return answer as Answer;
  }
}
