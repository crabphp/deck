// Draws the demo's made-up pictures, creatures for its players and covers for its games, into demo/public:
//
//     node tools/write-fixtures.mjs
//
// Each is put together from its number alone, so that it is the same each time. Nothing of them is in the package.

import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const to = join(dirname(fileURLToPath(import.meta.url)), '../demo/public');
const CREATURES = 48;
const COVERS = 24;

const random = (seed) => () => {
  seed = (seed + 0x6d2b79f5) | 0;
  let t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
  t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
  return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
};
const pick = (next, list) => list[Math.floor(next() * list.length)];

/** Where its head begins, how wide each of its rows is, and where its eyes are. */
const BODIES = [
  [2, [0, 0, 3, 4, 5, 5, 5, 5, 5, 5, 4, 0], 5],
  [2, [0, 0, 5, 5, 5, 5, 5, 5, 5, 5, 5, 0], 4],
  [2, [0, 0, 2, 4, 4, 5, 5, 5, 5, 5, 5, 5], 5],
  [3, [0, 0, 0, 2, 3, 4, 4, 5, 5, 6, 6, 0], 6],
  [2, [0, 0, 4, 4, 4, 4, 4, 2, 5, 5, 5, 0], 4],
];

/** One half of twelve by twelve boxes, which the other mirrors. 1 is its fur, 2 the shade, 3 light, 4 dark, 5 and 6 what it wears. */
function creature(seed) {
  const next = random(seed * 7919 + 13);
  const grid = Array.from({ length: 12 }, () => Array(6).fill(0));
  const put = (y, x, value) => {
    if (y >= 0 && y < 12 && x >= 0 && x < 6) grid[y][x] = value;
  };
  const [top, widths, eyes] = pick(next, BODIES);
  widths.forEach((width, y) => {
    for (let x = 0; x < width; x++) put(y, x, x === width - 1 && width > 2 ? 2 : 1);
  });
  for (let x = 0; x < 6; x++) if (grid[10][x]) put(10, x, 2);
  for (const x of widths[11] ? [0, 3] : [2, 3]) put(11, x, widths[11] ? 0 : 2);
  const edge = widths[top] - 1;
  pick(next, [
    () => [[top - 1, edge, 1], [top - 1, Math.max(0, edge - 1), 1], [top - 2, edge, 2]],
    () => [[top - 1, edge, 6], [top - 2, edge + 1, 6]],
    () => [[top - 1, 0, 2], [top - 2, 0, 5]],
    () => [[top - 1, 0, 5], [top - 1, 1, 5], [top - 2, 1, 5]],
    () => [...Array.from({ length: edge + 1 }, (_, x) => [top - 1, x, 5]), [top - 2, 0, 5], [top - 2, 2, 5]],
  ])().forEach((one) => put(...one));
  pick(next, [
    [[0, 1, 4]],
    [[0, 1, 4], [1, 1, 4]],
    [[0, 1, 4], [0, 2, 3]],
    [[0, 1, 4], [0, 2, 4]],
    [[0, 0, 4], [0, 1, 3], [-1, 0, 3]],
  ]).forEach(([y, x, value]) => put(eyes + y, x, value));
  pick(next, [[[0, 0, 4]], [[0, 1, 4], [1, 0, 4]], [[0, 0, 4], [0, 1, 3]], [[0, 3, 6]]]).forEach(([y, x, value]) => put(eyes + 2 + y, x, value));
  const hue = pick(next, [18, 45, 72, 105, 140, 165, 195, 225, 255, 285, 320, 350]);
  const other = (hue + pick(next, [60, 150, 200, 300])) % 360;
  const colors = ['', `oklch(.74 .135 ${hue})`, `oklch(.58 .13 ${hue})`, `oklch(.95 .03 ${hue})`, '#1c1a22', `oklch(.7 .16 ${other})`, `oklch(.9 .09 ${other})`];
  const paths = colors.map(() => '');
  grid.forEach((row, y) => row.forEach((value, x) => (paths[value] += `M${7 + x} ${y + 1}h1v1h-1zM${6 - x} ${y + 1}h1v1h-1z`)));
  const drawn = paths.map((d, value) => (value === 0 || d === '' ? '' : `<path fill="${colors[value]}" d="${d}"/>`)).join('');
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 14 14" shape-rendering="crispEdges"><path fill="oklch(.92 .045 ${other})" d="M0 0h14v14H0z"/>${drawn}</svg>\n`;
}

/** A sky, a sun and two rows of hills. */
function cover(seed) {
  const next = random(seed * 104729);
  const hue = next() * 360;
  const isNight = next() < 0.45;
  let drawn = '';
  const box = (x, y, width, height, color) => (drawn += `<path fill="${color}" d="M${x} ${y}h${width}v${height}h${-width}z"/>`);
  const deg = (value) => (value % 360).toFixed(0);
  box(0, 0, 12, 12, isNight ? `oklch(.33 .09 ${deg(hue)})` : `oklch(.84 .09 ${deg(hue)})`);
  box(0, 4, 12, 8, isNight ? `oklch(.43 .11 ${deg(hue + 25)})` : `oklch(.9 .08 ${deg(hue + 30)})`);
  const [x, y] = [2 + Math.floor(next() * 6), 1 + Math.floor(next() * 3)];
  const sun = `oklch(.93 .11 ${deg(70 + next() * 40)})`;
  box(x, y + 1, 4, 2, sun);
  box(x + 1, y, 2, 4, sun);
  for (const [least, most, color] of [
    [5, 9, `oklch(${isNight ? 0.55 : 0.66} .12 ${deg(hue + 150)})`],
    [8, 11, `oklch(.4 .1 ${deg(hue + 170)})`],
  ]) {
    let high = least + 1;
    for (let at = 0; at < 12; at++) {
      high = Math.max(least, Math.min(most, high + Math.floor(next() * 3) - 1));
      box(at, high, 1, 12 - high, color);
    }
  }
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 12 12" shape-rendering="crispEdges">${drawn}</svg>\n`;
}

for (const [folder, count, draw] of [
  ['avatars', CREATURES, creature],
  ['covers', COVERS, cover],
]) {
  mkdirSync(join(to, folder), { recursive: true });
  for (let number = 0; number < count; number++) writeFileSync(join(to, folder, `${number}.svg`), draw(number + 1));
}
console.log(`${CREATURES} creatures and ${COVERS} covers.`);
