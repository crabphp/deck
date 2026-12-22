import { root } from '../api';

/**
 * How high each part was when it was last seen, in this browser. A part that
 * is still to come keeps just that room, so nothing moves when it is there.
 */
const MOST = 400;
const place = (): string => `deck:heights:${root()}`;
let known: Map<string, number> | undefined;
let timer: ReturnType<typeof setTimeout> | undefined;

function all(): Map<string, number> {
  if (known !== undefined) return known;
  try {
    const kept: unknown = JSON.parse(localStorage.getItem(place()) ?? '[]');
    known = new Map(Array.isArray(kept) ? kept.filter((one): one is [string, number] => Array.isArray(one) && typeof one[1] === 'number') : []);
  } catch {
    // Something else under this name, or a browser that keeps nothing.
    known = new Map();
  }
  return known;
}

/** The same part is as high again only where it is about as wide. */
const nameOf = (part: string, width: number): string => `${part} ${Math.round(width / 80)}`;

export const heightOf = (part: string, width: number): number | undefined => all().get(nameOf(part, width));

export function keepHeight(part: string, width: number, height: number): void {
  const name = nameOf(part, width);
  const heights = all();
  if (heights.get(name) === height) return;
  heights.delete(name);
  heights.set(name, height);
  const oldest = heights.keys().next().value;
  if (heights.size > MOST && oldest !== undefined) heights.delete(oldest);
  clearTimeout(timer);
  timer = setTimeout(() => {
    try {
      localStorage.setItem(place(), JSON.stringify([...heights]));
    } catch {
      // Then the next visit guesses.
    }
  }, 500);
}
