import type { Chart, Color } from '../protocol';

/** How many colours are told apart, also by the colour-blind. Their order is part of that: see tokens.css. */
const COLORS = 8;
/** The colour in the order that one with a name is most like, so that it is not given to another as well. */
const LIKE: Record<Color, number> = { blue: 1, orange: 2, green: 6, amber: 4, red: 8, gray: 0 };

/** The colour of a series, and whether it is broken up, once there are more of them than colours. */
export interface Ink {
  color: string;
  broken: boolean;
}

/**
 * Each series has a colour of its own, by its place among all of them: hiding one changes none of the others.
 */
export function inksOf(series: Chart['series']): Ink[] {
  const taken = new Set(series.flatMap(({ color }) => (color === undefined ? [] : [LIKE[color]])));
  const free = Array.from({ length: COLORS }, (_, index) => index + 1).filter((number) => !taken.has(number));
  let next = 0;
  return series.map(({ color }) => {
    if (color !== undefined) return { color: `var(--ink-${color})`, broken: false };
    const at = next++;
    return { color: `var(--ink-${free[at % free.length] ?? 1})`, broken: at >= free.length };
  });
}
