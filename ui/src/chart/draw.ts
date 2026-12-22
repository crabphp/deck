import type { Chart } from '../protocol';
import type { Reach, Scale } from './scale';

/** Where everything of a chart is on its surface, in pixels. */
export interface Frame {
  left: number;
  top: number;
  width: number;
  height: number;
  /** The middle of a place, and how wide each is. */
  x: (at: number) => number;
  slot: number;
  y: (value: number) => number;
}

/** A line is drawn from edge to edge, as it goes on; a bar needs its whole width at each side. */
export function frameOf(is: Chart['is'], count: number, scale: Scale, box: { left: number; top: number; width: number; height: number }): Frame {
  const { left, top, width, height } = box;
  const isBar = is === 'bar';
  const edge = isBar ? width / count / 2 : count === 1 ? width / 2 : Math.min(width / count / 2, 26);
  const slot = isBar ? width / count : count === 1 ? width : (width - 2 * edge) / (count - 1);
  const span = scale.high - scale.low || 1;
  return {
    ...box,
    slot,
    x: (at) => left + edge + at * slot,
    y: (value) => top + height - ((value - scale.low) / span) * height,
  };
}

const THICK = 28;
const n = (value: number): string => value.toFixed(1).replace(/\.0$/, '');

/** All bars of one series in one path, as a page may have thousands. */
export function barsOf(reaches: (Reach | null)[], which: number, among: number, isStacked: boolean, { x, y, slot }: Frame): string {
  const beside = isStacked ? 1 : among;
  // Bars thinner than a point with gaps between them are only a flicker: then they are one surface.
  const group = slot < 3 ? slot * 1.04 : Math.min(slot * (slot < 6 ? 0.86 : 0.76), beside * THICK);
  const gap = group / beside >= 5 ? 2 : group / beside >= 3 ? 1 : 0;
  const width = Math.max(0.6, (group - gap * (beside - 1)) / beside);
  const place = isStacked ? 0 : which;
  let path = '';
  reaches.forEach((reach, at) => {
    if (reach === null || reach.from === reach.to) return;
    const left = x(at) - group / 2 + place * (width + gap);
    const isDown = reach.to < reach.from;
    const root = y(reach.from);
    let end = y(reach.to);
    // What is very little is still there, and is not to look like nothing.
    if (Math.abs(root - end) < 1.5) end = root + (isDown ? 1.5 : -1.5);
    const height = Math.abs(root - end);
    // Between two of a stack the card is seen, and no line is needed around them.
    const start = isStacked && reach.from !== 0 && height > 4 ? root + (isDown ? 1.5 : -1.5) : root;
    const round = reach.isEnd && width >= 5 ? Math.min(3.5, width / 2, Math.abs(start - end)) : 0;
    const back = isDown ? -round : round;
    path += `M${n(left)} ${n(start)}V${n(end + back)}`;
    path += round === 0 ? `H${n(left + width)}` : `Q${n(left)} ${n(end)} ${n(left + round)} ${n(end)}H${n(left + width - round)}Q${n(left + width)} ${n(end)} ${n(left + width)} ${n(end + back)}`;
    path += `V${n(start)}Z`;
  });
  return path;
}

/** A line, broken where there is no value, and what is under it. A point with none beside it is no line, and is given apart. */
export function linesOf(reaches: (Reach | null)[], { x, y }: Frame): { line: string; area: string; alone: number[] } {
  let line = '';
  let area = '';
  const alone: number[] = [];
  let from = 0;
  const end = (to: number) => {
    if (to - from === 1) alone.push(from);
    if (to - from < 2) return;
    const part = reaches.slice(from, to) as Reach[];
    const over = part.map(({ to: value }, index) => `${n(x(from + index))} ${n(y(value))}`).join('L');
    const under = part.map(({ from: value }, index) => `${n(x(from + index))} ${n(y(value))}`).reverse().join('L');
    line += `M${over}`;
    area += `M${over}L${under}Z`;
  };
  reaches.forEach((reach, at) => {
    if (reach !== null) return;
    end(at);
    from = at + 1;
  });
  end(reaches.length);
  return { line, area, alone };
}
