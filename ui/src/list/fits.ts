import type { Column, List } from '../protocol';

/** About how wide a letter is in a table, and in its heads, and what is left free around a value. */
const LETTER = 7.6;
const SMALL = 6.9;
const AROUND = 16;
/** Words of more than this go over several lines, and need no more room than that. */
const WORDS = 150;
const TICK = 46;
const ACT = 36;

/**
 * Whether the columns stand beside each other in so little room. A few
 * numbers do, and are compared far more easily so than as a card for each
 * row; what does not is not to be scrolled sideways on a phone.
 *
 * @param acts How many buttons each row has.
 */
export function fits(list: List, columns: Column[], width: number, acts: number): boolean {
  let needed = 8 + (list.bulk.length > 0 ? TICK : 0) + acts * ACT;
  for (const column of columns) {
    const place = list.columns.indexOf(column);
    let longest = 0;
    for (const { cells } of list.rows) {
      const value = cells[place];
      if (value === null || value === undefined) continue;
      const more = (value.badge === undefined ? 0 : 18) + (value.copy === undefined ? 0 : 30) + (value.icon === undefined || column.is === 'icon' ? 0 : 24);
      const letters = column.is === 'image' ? 40 : column.is === 'icon' ? 18 : value.text.length * LETTER;
      longest = Math.max(longest, letters + more);
    }
    // A head may go over two lines, but not in the middle of a word.
    const word = Math.max(...column.label.split(' ').map(({ length }) => length));
    const head = Math.max(word, Math.ceil(column.label.length / 2) + 1) * SMALL + (column.sortable === true ? 17 : 0);
    needed += Math.max(head, column.end === true ? longest : Math.min(longest, WORDS)) + AROUND;
  }
  return needed <= width;
}
