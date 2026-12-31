import { lengthOf } from '../parts/measure';
import type { Column, List } from '../protocol';

/** What stands around a value, and what a name has at least before its columns give way. */
const AROUND = 22;
const LEAD = 200;
export const TICK = 46;
const LEAST = 62;
/** Words of more than this are cut off in a list, and are seen whole by whoever points at them. */
const MOST = 250;

/** How wide each column is, by the longest of its values on this page, so that they stand still while one scrolls. */
export function widthsOf(list: List, columns: Column[]): Map<Column, number> {
  return new Map(
    columns.map((column) => {
      const place = list.columns.indexOf(column);
      const head = lengthOf(column.label, 12.5) + (column.sortable === true ? 20 : 4);
      let longest = 0;
      for (const { cells } of list.rows) {
        const value = cells[place];
        if (value === null || value === undefined) continue;
        const words = column.is === 'image' ? 44 : column.is === 'icon' && value.icon !== undefined ? 18 : lengthOf(value.text, column.mono === true ? 14.5 : 13.5);
        const more = (value.badge === undefined ? 0 : 16) + (value.icon === undefined || column.is === 'icon' ? 0 : 24) + (value.tag === undefined ? 0 : lengthOf(value.tag, 12.5) + 24) + (value.copy === undefined ? 0 : 30) + (value.picture === undefined ? 0 : 38);
        longest = Math.max(longest, words + more, value.under === undefined ? 0 : lengthOf(value.under, 12.5));
      }
      return [column, Math.ceil(Math.max(LEAST, Math.min(MOST, Math.max(head, longest)) + AROUND))];
    }),
  );
}

/** How much room the buttons of the rows need: that of the row with the most of them. */
export function actsOf(list: List, open: ReadonlySet<string>): number {
  const one = new Map(list.actions.map((act) => [act.name, act.quiet === true && act.mark !== undefined ? 30 : lengthOf(act.label, 13) + (act.mark === undefined ? 26 : 48)]));
  const most = Math.max(
    0,
    ...list.rows.map(({ can }) => {
      const shown = can.filter((name) => open.has(name));
      return shown.reduce((sum, name) => sum + (one.get(name) ?? 0) + 4, 0) + (can.length > shown.length ? 34 : 0);
    }),
  );
  return Math.ceil(Math.max(44, most + 20));
}

/** How wide a table is at least, whose name takes what the others leave. */
export function leastOf(columns: Column[], widths: Map<Column, number>, lead: Column | undefined, others: number): number {
  return columns.reduce((sum, column) => sum + (column === lead ? LEAD : (widths.get(column) ?? 0)), others);
}

/** The columns there is room for: the last go first, but never the name and what the rows are in order of. */
export function fitting(columns: Column[], widths: Map<Column, number>, lead: Column | undefined, others: number, room: number, sort: string | null): Column[] {
  let some = columns;
  while (leastOf(some, widths, lead, others) > room) {
    const last = some.findLast((column) => column !== lead && column.name !== sort?.replace(/^-/, ''));
    if (last === undefined) break;
    some = some.filter((column) => column !== last);
  }
  return some;
}
