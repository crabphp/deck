import type { Failure } from './protocol';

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

/** Where the panel is, with a slash at its end: "/admin/". */
export const root = (): string => new URL('.', document.baseURI).pathname;

export async function ask<Answer>(path: string, options: { body?: unknown; signal?: AbortSignal } = {}): Promise<Answer> {
  const { body, signal } = options;
  let response: Response;
  try {
    response = await fetch(`${root()}api${path}`, {
      method: body === undefined ? 'GET' : 'POST',
      headers: { Accept: 'application/json', ...(body === undefined ? {} : { 'Content-Type': 'application/json' }) },
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
      ...(signal === undefined ? {} : { signal }),
    });
  } catch {
    throw new ApiError(0, 'The server did not answer.');
  }
  const answer: unknown = await response.json().catch(() => null);
  if (!response.ok || answer === null) {
    const said = (answer as Partial<Failure> | null)?.error?.message;
    throw new ApiError(response.ok ? 502 : response.status, said ?? 'The server gave no answer that can be read.');
  }
  return answer as Answer;
}
