import { describe, expect, it } from 'vitest';
import { inksOf } from '../src/chart/colors';
import { barsOf, frameOf, linesOf } from '../src/chart/draw';
import { labelsUnder, reaches, scaleOf, totalOf, writeTicks } from '../src/chart/scale';
import { columnsOf } from '../src/chart/StatsPart';
import { halvesOf } from '../src/blocks/Blocks';
import type { Block, Series } from '../src/protocol';

const series = (name: string, values: (number | null)[], write: (value: number) => string = String): Series => ({ name, values, shown: values.map((value) => (value === null ? null : write(value))) });
const scale = (values: number[], more: Partial<Parameters<typeof scaleOf>[1]> = {}) => scaleOf(values, { most: 5, whole: false, ...more });
const letters = (text: string) => text.length * 7;

describe('the scale of a chart', () => {
  it('has round numbers that all values are within, from nothing on', () => {
    expect(scale([3900, 4860]).ticks).toEqual([0, 2000, 4000, 6000]);
    expect(scale([0.1, 0.32]).ticks).toEqual([0, 0.1, 0.2, 0.3, 0.4]);
    expect(scale([-120, 1140]).ticks).toEqual([-500, 0, 500, 1000, 1500]);
  });
  it('keeps the ends it is told, unless a value is past them', () => {
    expect(scale([12, 40], { min: 0, max: 100 })).toMatchObject({ low: 0, high: 100 });
    expect(scale([12, 130], { min: 0, max: 100 }).high).toBeGreaterThanOrEqual(130);
    expect(scale([1100, 1200], { min: 1000 }).low).toBe(1000);
  });
  it('is one also for nothing, for one value, and for values that are all the same', () => {
    for (const values of [[], [0], [0, 0], [7, 7], [-3], [1e-9], [4e12]]) {
      const { low, high, ticks } = scale(values);
      expect(high, String(values)).toBeGreaterThan(low);
      expect(ticks.length).toBeGreaterThan(1);
      expect(ticks.length).toBeLessThan(9);
    }
  });
  it('never counts half a player', () => {
    expect(scale([1, 2], { whole: true }).ticks).toEqual([0, 1, 2]);
    expect(scale([0, 9], { whole: true }).ticks.every(Number.isInteger)).toBe(true);
  });
  it('writes its numbers one way', () => {
    expect(writeTicks([0, 25, 50, 75, 100])).toEqual(['0', '25', '50', '75', '100']);
    expect(writeTicks([0, 2.5, 5])).toEqual(['0', '2.5', '5.0']);
    expect(writeTicks([-500, 0, 500])).toEqual(['−500', '0', '500']);
    expect(writeTicks([0, 25000, 50000])).toEqual(['0', '25K', '50K']);
    expect(writeTicks([0, 2.5e6, 5e6])).toEqual(['0', '2.5M', '5.0M']);
  });
});

describe('what is under a chart', () => {
  it('leaves out days that have no room, counted back from the last', () => {
    const under = labelsUnder(Array.from({ length: 90 }, (_, day) => `2026-10-${day}`), 6, letters);
    expect(under.labels.at(-1)?.at).toBe(89);
    expect(under.labels.length).toBeLessThan(8);
  });
  it('never leaves out the name of a thing', () => {
    const names = ['Signups', 'Game in 24 h', 'Saw paywall', 'Still Pro after purchase'];
    expect(labelsUnder(names, 90, letters).labels).toHaveLength(4);
    expect(labelsUnder(names, 90, letters).slanted).toBe(false);
    expect(labelsUnder(names, 40, letters)).toMatchObject({ slanted: true, labels: { length: 4 } });
  });
});

describe('the marks of a chart', () => {
  it('stacks what is below nothing downwards, and rounds only the outer ends', () => {
    const [a, b, c] = reaches([series('a', [3]), series('b', [-2]), series('c', [4])], 1, true);
    expect([a?.[0], b?.[0], c?.[0]]).toEqual([
      { from: 0, to: 3, isEnd: false },
      { from: 0, to: -2, isEnd: true },
      { from: 3, to: 7, isEnd: true },
    ]);
  });
  it('breaks a line where there is no value, and shows a point that has none beside it', () => {
    const [row = []] = reaches([series('a', [1, 2, null, 5, null, 3, 4])], 7, false);
    const frame = frameOf('line', 7, scale([5]), { left: 0, top: 0, width: 700, height: 100 });
    const { line, alone } = linesOf(row, frame);
    expect(line.match(/M/g)).toHaveLength(2);
    expect(alone).toEqual([3]);
  });
  it('keeps every bar on its surface, one or four hundred', () => {
    for (const count of [1, 2, 31, 400]) {
      const [row = []] = reaches([series('a', Array(count).fill(5))], count, false);
      const path = barsOf(row, 0, 1, false, frameOf('bar', count, scale([5]), { left: 40, top: 10, width: 300, height: 100 }));
      const across = [...path.matchAll(/[MH]([\d.]+)/g)].map(([, x]) => Number(x));
      expect(path.match(/M/g)).toHaveLength(count);
      expect(Math.min(...across)).toBeGreaterThanOrEqual(39.9);
      expect(Math.max(...across)).toBeLessThanOrEqual(340.1);
    }
  });
  it('gives each series a colour that stays, and none twice while there are enough', () => {
    const some = inksOf([{ ...series('a', []), color: 'green' as const }, series('b', []), series('c', [])]);
    expect(some.map(({ color }) => color)).toEqual(['var(--ink-green)', 'var(--ink-1)', 'var(--ink-2)']);
    const many = inksOf(Array.from({ length: 12 }, (_, index) => series(String(index), [])));
    expect(new Set(many.map(({ color, broken }) => color + broken)).size).toBe(12);
  });
  it('writes a sum only when it knows how', () => {
    expect(totalOf([series('a', [1.5], (v) => `${v} GB`), series('b', [2], (v) => `${v} GB`)], 0)).toBe('3.5 GB');
    expect(totalOf([series('a', [90], () => '1 h 30 min'), series('b', [2])], 0)).toBeNull();
    expect(totalOf([series('a', [1], (v) => `USD ${v}`), series('b', [2], (v) => `EUR ${v}`)], 0)).toBeNull();
  });
});

describe('how parts and numbers are laid out', () => {
  it('leaves no hole beside a part', () => {
    const chart = (wide?: true): Block => ({ is: 'chart', id: 'a', title: 'A', ...(wide === undefined ? {} : { wide }) });
    expect(halvesOf([chart(), chart(), chart()])).toEqual([true, true, false]);
    expect(halvesOf([chart(true), chart(), chart(true), chart(), chart()])).toEqual([false, false, false, true, true]);
    expect(halvesOf([])).toEqual([]);
  });
  it('fills the last line of numbers as far as it can', () => {
    expect(columnsOf(10, 1130)).toBe(5);
    expect(columnsOf(4, 1130)).toBe(4);
    expect(columnsOf(4, 600)).toBe(2);
    expect(columnsOf(5, 350)).toBe(2);
    expect(columnsOf(1, 350)).toBe(1);
  });
});
