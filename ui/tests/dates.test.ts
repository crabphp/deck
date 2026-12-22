import { describe, expect, it } from 'vitest';
import { daysAfter, monthsAfter, parse, timeOf, weekdayOf, written } from '../src/parts/dates';
import { kindOf, largest, move, pull, turned, whole } from '../src/parts/cut';

const today = { year: 2026, month: 12, day: 22 };

describe('a date in a field', () => {
  it('is written as the lists write it, and what is none stays', () => {
    expect(written('2026-12-02T09:05', true)).toBe('2 Dec 2026, 09:05');
    expect(written('2026-12-02', false)).toBe('2 Dec 2026');
    expect(written('soon', true)).toBe('soon');
  });
  it('is read however it is typed, the day before the month', () => {
    for (const text of ['22 Dec 2026, 09:00', '22 december 2026 9:00', 'Dec 22, 2026 9am', '2026-12-22 09:00', '2026-12-22T09:00', '22/12/2026 9', '22.12.26 0900', 'today 9', '22 Dec at 9:00']) {
      expect(parse(text, true, today), text).toBe('2026-12-22T09:00');
    }
    expect(parse('5/4/2026', false, today)).toBe('2026-04-05');
    expect(parse('tomorrow', false, today)).toBe('2026-12-23');
  });
  it('is not guessed at', () => {
    for (const text of ['', '31 Feb 2026', '2026-13-01', '22', '12 foo 2026', '22 Dec 2026 25:00', '2026-1']) expect(parse(text, true, today), text).toBeNull();
    expect(parse('22 Dec 2026, 09:00', false, today)).toBeNull();
  });
  it('comes back as it was written', () => {
    for (let days = 0; days < 800; days += 13) {
      const day = daysAfter(today, days);
      const value = `${day.year}-${String(day.month).padStart(2, '0')}-${String(day.day).padStart(2, '0')}T23:59`;
      expect(parse(written(value, true), true, today)).toBe(value);
    }
  });
  it('goes over the ends of months and years', () => {
    expect(monthsAfter({ year: 2026, month: 1, day: 31 }, 1)).toEqual({ year: 2026, month: 2, day: 28 });
    expect(monthsAfter({ year: 2026, month: 1, day: 5 }, -1)).toEqual({ year: 2025, month: 12, day: 5 });
    expect(weekdayOf(today)).toBe(1);
  });
  it('knows the hours of both clocks', () => {
    expect(['9', '9:30', '0930', '9.30 pm', '12 am', '24:00', '13 pm', 'x'].map(timeOf)).toEqual(['09:00', '09:30', '09:30', '21:30', '00:00', null, null, null]);
  });
});

describe('cutting a picture', () => {
  const all = { width: 400, height: 300 };
  it('begins with the largest part of its shape', () => {
    expect(largest(all, null)).toEqual({ x: 0, y: 0, width: 400, height: 300 });
    expect(largest(all, 1)).toEqual({ x: 50, y: 0, width: 300, height: 300 });
    expect(largest(all, 2)).toEqual({ x: 0, y: 50, width: 400, height: 200 });
  });
  it('stays within the picture and in its shape, however far it is pulled', () => {
    for (const ratio of [null, 1, 2 / 3, 16 / 9]) {
      for (const edge of ['nw', 'ne', 'se', 'sw'] as const) {
        for (const [dx, dy] of [[-900, 5], [900, -20], [30, 900], [-7, -900], [3, 2]] as const) {
          const start = { ...largest({ width: 100, height: 100 }, ratio), x: 120, y: 90 };
          const { x, y, width, height } = pull(start, edge, dx, dy, all, ratio);
          expect(Math.min(x, y)).toBeGreaterThanOrEqual(-1e-6);
          expect(x + width).toBeLessThanOrEqual(400 + 1e-6);
          expect(y + height).toBeLessThanOrEqual(300 + 1e-6);
          expect(Math.min(width, height)).toBeGreaterThan(8);
          if (ratio !== null) expect(width / height).toBeCloseTo(ratio);
          // The corner across from it has not moved.
          expect(edge.includes('w') ? x + width : x).toBeCloseTo(edge.includes('w') ? start.x + start.width : start.x);
        }
      }
    }
  });
  it('moves no further than the edge, and turns with the picture', () => {
    expect(move({ x: 10, y: 10, width: 100, height: 50 }, 999, -999, all)).toEqual({ x: 300, y: 0, width: 100, height: 50 });
    let rect = { x: 10, y: 20, width: 100, height: 50 };
    let size = all;
    for (let turn = 0; turn < 4; turn++) {
      rect = turned(rect, size);
      size = { width: size.height, height: size.width };
    }
    expect(rect).toEqual({ x: 10, y: 20, width: 100, height: 50 });
    expect(whole({ x: 0.4, y: 0, width: 399.8, height: 300.4 }, all)).toEqual({ x: 0, y: 0, width: 400, height: 300 });
  });
  it('knows what it can write again', () => {
    expect(kindOf({ name: 'a.JPG' })).toBe('image/jpeg');
    expect(kindOf({ name: 'a.png', type: 'image/gif' })).toBeNull();
    expect(kindOf({ name: 'a.svg' })).toBeNull();
  });
});
