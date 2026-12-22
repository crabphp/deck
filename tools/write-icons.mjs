// Writes resources/icons from the npm package of Hugeicons' free set, once for each release of it:
//
//     npm pack @hugeicons/core-free-icons@4.5.1 && mkdir icons && tar xzf hugeicons-*.tgz -C icons
//     node tools/write-icons.mjs icons/package
//
// The package's files are read as text and never run. Of each icon a line is kept: its name, and the data of its paths
// that are drawn as lines, that are filled, and that are filled by the even-odd rule, with tabs between, or the icon it is
// another name of. Every line is of
// one width in Deck, so what the set says of widths, caps and colours is left out.

import { copyFileSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const from = process.argv[2];
if (from === undefined) throw new Error('Say where the package is: node tools/write-icons.mjs icons/package');
const to = join(dirname(fileURLToPath(import.meta.url)), '../resources/icons');
const short = (number) => String(Math.round(number * 1000) / 1000);

/** "GameController01Icon" as "game-controller-01", as Hugeicons writes it. */
const nameOf = (file) =>
  file
    .replace(/Icon\.js$/, '')
    .replace(/(?<![0-9](?=x[0-9]))([a-z])(?=[A-Z0-9])|([A-Z])(?=[0-9]|[A-Z][a-z])|([0-9])(?=[A-Z])/g, '$&-')
    .toLowerCase();

function circle({ cx, cy, r, rx = r, ry = r, transform }, name) {
  let [x, y] = [Number(cx), Number(cy)];
  if (transform !== undefined) {
    const numbers = transform.match(/-?[\d.]+(?:e-?\d+)?/g).map(Number);
    if (transform.startsWith('matrix')) {
      const [a, b, c, d, e, f] = numbers;
      [x, y] = [a * x + c * y + e, b * x + d * y + f];
      // Turned by a right angle, or in a mirror, a round thing stays as it is; an oval might not.
      if (rx !== ry) throw new Error(`${name} moves an ellipse.`);
    } else if (transform.startsWith('rotate(180')) {
      [x, y] = [2 * numbers[1] - x, 2 * numbers[2] - y];
    } else throw new Error(`${name} has ${transform}.`);
  }
  const [w, h] = [Number(rx), Number(ry)];
  return `M${short(x - w)} ${short(y)}A${short(w)} ${short(h)} 0 1 0 ${short(x + w)} ${short(y)}A${short(w)} ${short(h)} 0 1 0 ${short(x - w)} ${short(y)}Z`;
}

function rect({ x = 0, y = 0, width, height, rx = 0 }) {
  const [l, t, w, h, r] = [x, y, width, height, rx].map(Number);
  const corner = (dx, dy) => (r === 0 ? '' : `A${r} ${r} 0 0 1 ${short(dx)} ${short(dy)}`);
  return `M${short(l + r)} ${short(t)}H${short(l + w - r)}${corner(l + w, t + r)}V${short(t + h - r)}${corner(l + w - r, t + h)}H${short(l + r)}${corner(l, t + h - r)}V${short(t + r)}${corner(l + r, t)}Z`;
}

const known = new Set(['d', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'width', 'height', 'transform', 'key', 'opacity']);
const drawn = new Set(['stroke', 'strokeWidth', 'strokeLinecap', 'strokeLinejoin', 'fill', 'fillRule', 'clipRule']);
const lines = new Map();
for (const file of readdirSync(join(from, 'dist/esm')).filter((one) => one.endsWith('Icon.js'))) {
  const text = readFileSync(join(from, 'dist/esm', file), 'utf8').match(/const \w+ = (\[[\s\S]*?\n\]);/)?.[1];
  if (text === undefined) throw new Error(`${file} is not written as expected.`);
  const shapes = JSON.parse(text.replace(/([{,]\s*)(\w+):/g, '$1"$2":'));
  const [line, fill, odd] = [[], [], []];
  for (const [tag, its] of shapes) {
    const strange = Object.keys(its).find((one) => !known.has(one) && !drawn.has(one));
    if (strange !== undefined) throw new Error(`${file} has "${strange}", which this does not know.`);
    const path = tag === 'path' ? its.d.trim() : tag === 'rect' ? rect(its) : circle(its, file);
    // They are written after one another in one path, where a "m" would begin at the end of the one before.
    if (!/^M[-MLHVCSQTAZ\d.\s,e]+$/.test(path)) throw new Error(`${file} has a path that cannot follow another.`);
    if (its.stroke !== undefined) line.push(path);
    if (its.fill !== undefined && its.fill !== 'none') (its.fillRule === 'evenodd' ? odd : fill).push(path);
  }
  const name = nameOf(file);
  if (lines.has(name)) throw new Error(`Two icons are called ${name}.`);
  lines.set(name, [name, line.join(''), fill.join(''), odd.join('')].join('\t').replace(/\t+$/, ''));
}
// Some have a second name in the package, "HomeIcon" for "Home01Icon". It is kept as ">home-01".
const barrel = readFileSync(join(from, 'dist/esm/index.barrel.js'), 'utf8');
for (const [, other, file] of barrel.matchAll(/default as (\w+Icon) \} from '\.\/(\w+Icon)\.js'/g)) {
  const [name, of] = [nameOf(`${other}.js`), nameOf(`${file}.js`)];
  if (!lines.has(of)) throw new Error(`${name} is another name of ${of}, which there is not.`);
  if (!lines.has(name)) lines.set(name, `${name}\t>${of}`);
}
const { version } = JSON.parse(readFileSync(join(from, 'package.json'), 'utf8'));
const sorted = [...lines.keys()].sort().map((name) => lines.get(name));
writeFileSync(join(to, 'hugeicons.tsv'), `${sorted.join('\n')}\n`);
copyFileSync(join(from, 'LICENSE.md'), join(to, 'LICENSE.md'));
console.log(`${sorted.length} names of ${version}.`);
