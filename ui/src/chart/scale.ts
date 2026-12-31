import type { Series } from '../protocol';

/** Where the values of a chart stand on its height, and the numbers written beside it. */
export interface Scale {
  low: number;
  high: number;
  ticks: number[];
}

/** One bar, or one point of a stacked line: from where to where it reaches. */
export interface Reach {
  from: number;
  to: number;
  /** Whether nothing of its stack goes on after it, so that its end is the round one. */
  isEnd: boolean;
}

/**
 * A scale with round numbers that all values are within. It begins at nothing
 * unless it is told otherwise: from anywhere else a bar would lie about how much more one is than another.
 *
 * @param most How many numbers there is room for.
 */
export function scaleOf(values: number[], { min, max, most, whole }: { min?: number | undefined; max?: number | undefined; most: number; whole: boolean }): Scale {
  const least = Math.min(min ?? 0, ...values);
  const largest = Math.max(max ?? (min === undefined ? 0 : min), ...values);
  const span = largest - least || Math.abs(largest) || 1;
  const step = roundStep(span / Math.max(1, most - 1), whole);
  // An end that was asked for stays where it is, such as the 100 of a percentage.
  const low = least === min ? least : Math.floor(tidy(least / step)) * step;
  const high = largest === max && largest > least ? largest : Math.ceil(tidy((largest === least ? least + span : largest) / step)) * step;
  const ticks: number[] = [];
  for (let at = Math.ceil(tidy(low / step)); tidy(at * step) <= tidy(high); at++) ticks.push(tidy(at * step));
  return { low: tidy(low), high: tidy(high), ticks };
}

/** 1, 2, 2.5 or 5 times a power of ten: what people count in. Half a player is never counted. */
function roundStep(least: number, whole: boolean): number {
  const power = 10 ** Math.floor(Math.log10(least));
  const step = [1, 2, 2.5, 5, 10].map((times) => tidy(times * power)).find((one) => one >= tidy(least) && !(whole && one > 1 && !Number.isInteger(one))) ?? 10 * power;
  return whole ? Math.max(1, step) : step;
}

/** Without what a computer adds to a sum of tenths: 0.30000000000000004. */
const tidy = (value: number): number => Number(value.toPrecision(12));

/** The numbers beside a chart are all written one way: with K, M or B once the largest is long. */
export function writeTicks(ticks: number[]): string[] {
  const largest = Math.max(...ticks.map(Math.abs), 0);
  const [size, letter] = largest >= 1e9 ? [1e9, 'B'] : largest >= 1e6 ? [1e6, 'M'] : largest >= 1e4 ? [1e3, 'K'] : [1, ''];
  const step = ticks.length > 1 ? Math.abs((ticks[1] ?? 0) - (ticks[0] ?? 0)) / size : 1;
  // As many digits as the step has: 25 has none, 2.5 has one.
  let digits = 0;
  while (digits < 6 && !Number.isInteger(tidy(step * 10 ** digits))) digits++;
  return ticks.map((tick) => (tick === 0 ? '0' : `${minus((tick / size).toLocaleString('en', { minimumFractionDigits: digits, maximumFractionDigits: digits }))}${letter}`));
}
const minus = (text: string): string => text.replace('-', '−');

/** A number as people write it. */
export const write = (value: number): string => minus(value.toLocaleString('en', { maximumFractionDigits: 2 }));

/** How a value is written: PHP's way. */
export const said = (series: Series | undefined, at: number): string => series?.shown[at] ?? '—';

/**
 * The sum of a stack at one place, written as its parts are. PHP's way of
 * writing is not known here, so there is only one where each part is a plain
 * number with the same words around it.
 */
export function totalOf(series: Series[], at: number): string | null {
  let around: string | null = null;
  let sum = 0;
  /** Money is written with its cents, be they none. */
  let digits = 0;
  for (const { values, shown } of series) {
    const value = values[at];
    if (value === null || value === undefined) continue;
    const [, before, number, cents = '', after] = /^(\D*?[−-]?)(\d[\d,]*)(\.\d+)?(\D*)$/.exec(shown[at] ?? '') ?? [];
    if (before === undefined || number === undefined || after === undefined) return null;
    if (Math.abs(Number(number.replaceAll(',', '') + cents) - Math.abs(value)) > 0.005) return null;
    const words = `${before.replace(/[−-]$/, '')}#${after}`;
    if (around !== null && around !== words) return null;
    around = words;
    if (cents.length === 3 || cents === '') digits = cents === '' && digits === 0 ? 0 : 2;
    sum += value;
  }
  const all = tidy(sum);
  const written = minus(all.toLocaleString('en', { minimumFractionDigits: Number.isInteger(all) && digits === 0 ? 0 : digits, maximumFractionDigits: 2 }));
  return around === null ? null : around.replace('#', () => written);
}

/** What stands at the number itself, and needs no line of its own above the axis. */
export const isSign = (unit: string): boolean => /^[%°×]/.test(unit) || isMoney(unit);
const isMoney = (unit: string): boolean => /^[$£€¥]$/.test(unit);

/** What is a sign stands at the number, before it when it is one of money, and what is a word beside it. */
export const withUnit = (text: string, unit: string | undefined): string => (unit === undefined || unit === '' ? text : isMoney(unit) ? text.replace(/^−?/, (sign) => sign + unit) : isSign(unit) ? text + unit : `${text} ${unit}`);

/** How far each series reaches at each place. What is below nothing is stacked downwards, on its own. */
export function reaches(series: Series[], count: number, isStacked: boolean): (Reach | null)[][] {
  const out: (Reach | null)[][] = series.map(() => Array<Reach | null>(count).fill(null));
  for (let at = 0; at < count; at++) {
    const sums = { up: 0, down: 0 };
    const last: { up?: Reach; down?: Reach } = {};
    series.forEach(({ values }, which) => {
      const value = values[at];
      const row = out[which];
      if (value === null || value === undefined || row === undefined) return;
      if (!isStacked) {
        row[at] = { from: 0, to: value, isEnd: true };
        return;
      }
      const way = value < 0 ? 'down' : 'up';
      const reach: Reach = { from: sums[way], to: tidy(sums[way] + value), isEnd: false };
      sums[way] = reach.to;
      row[at] = reach;
      if (value !== 0) last[way] = reach;
    });
    if (last.up !== undefined) last.up.isEnd = true;
    if (last.down !== undefined) last.down.isEnd = true;
  }
  return out;
}

/**
 * Which labels are written under the chart. A few are all written, over
 * several lines or slanted when they must; of many, every so manieth that fits.
 */
export interface Under {
  labels: { at: number; lines: string[] }[];
  slanted: boolean;
  /** How many lines the longest takes, or for slanted ones how high they reach. */
  height: number;
}

const LINE = 15;
const FEW = 12;
const LONGEST = 18;

export function labelsUnder(labels: string[], slot: number, measure: (text: string) => number): Under {
  const all = labels.map((label, at) => ({ at, lines: [label] }));
  const widest = Math.max(0, ...labels.map(measure));
  if (widest + 10 <= slot || labels.length === 1) return { labels: all, slanted: false, height: LINE };
  if (labels.length <= FEW) {
    const wrapped = labels.map((label) => wrap(label, slot - 8, measure));
    if (wrapped.every((lines) => lines !== null && lines.length <= 3)) {
      const lines = Math.max(...wrapped.map((one) => one?.length ?? 1));
      return { labels: wrapped.map((one, at) => ({ at, lines: one ?? [] })), slanted: false, height: lines * LINE };
    }
    // Days in a row can be left out, and the names of things cannot.
    if (!labels.every((label) => /\d/.test(label)) || widest > 90) {
      const short = labels.map((label) => (label.length > LONGEST ? `${label.slice(0, LONGEST - 1).trimEnd()}…` : label));
      const reach = Math.max(...short.map(measure));
      return { labels: short.map((label, at) => ({ at, lines: [label] })), slanted: true, height: Math.ceil(reach * Math.SQRT1_2) + 12 };
    }
  }
  // At the edge the last is moved in by up to half its length, and the one before it needs its room all the same.
  const apart = Math.max(widest + 20, widest * 1.5 + 8 - Math.min(slot / 2, 26));
  const every = stepOf(Math.ceil(apart / slot), labels.length);
  // The last is the one that is looked for, so it is counted back from there.
  return { labels: all.filter(({ at }) => (labels.length - 1 - at) % every === 0), slanted: false, height: LINE };
}

/** Days are counted in weeks sooner than in sixes. */
const stepOf = (least: number, count: number): number => {
  const step = [1, 2, 3, 4, 5, 7, 10, 14, 15, 20, 28, 30, 50, 60, 90, 100].find((one) => one >= least) ?? least;
  return step >= count ? Math.max(1, count - 1) : step;
};

function wrap(label: string, room: number, measure: (text: string) => number): string[] | null {
  const lines: string[] = [];
  for (const word of label.split(' ')) {
    const last = lines.at(-1);
    if (measure(word) > room) return null;
    if (last !== undefined && measure(`${last} ${word}`) <= room) lines[lines.length - 1] = `${last} ${word}`;
    else lines.push(word);
  }
  return lines;
}
