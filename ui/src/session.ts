/**
 * Who is signed in, and whether they are. When a session ends in the middle of
 * something, the questions that were refused wait here and are asked again
 * after signing in, so nothing that was open is lost. That is for the same
 * person: what one began is not done in the name of the next.
 */
let waiting: PromiseWithResolvers<void> | null = null;
let who: string | null = null;
const listeners = new Set<() => void>();
const tell = () => listeners.forEach((listener) => listener());

export const subscribe = (listener: () => void): (() => void) => {
  listeners.add(listener);
  return () => listeners.delete(listener);
};

export const isEnded = (): boolean => waiting !== null;

/** The id of whose screen this is; null while nobody is known. */
export const person = (): string | null => who;
export function isOf(id: string | null): void {
  who = id;
}

/** The server knows nobody. Resolves once someone has signed in. */
export function ended(): Promise<void> {
  if (waiting === null) {
    waiting = Promise.withResolvers<void>();
    tell();
  }
  return waiting.promise;
}

export function begun(): void {
  const was = waiting;
  waiting = null;
  was?.resolve();
  tell();
}
