/** What a button of the Markdown field does. */
export type Turn = 'bold' | 'italic' | 'heading' | 'bullets' | 'numbers' | 'quote' | 'source' | 'link';

/** Writes something in place of what is from one letter to another, and then marks a part of the text. */
export interface Edit {
  from: number;
  to: number;
  text: string;
  select: [number, number];
}

const AROUND: Partial<Record<Turn, { sign: string; empty: string }>> = {
  bold: { sign: '**', empty: 'bold words' },
  italic: { sign: '_', empty: 'words' },
};

const LINES: Partial<Record<Turn, { is: RegExp; put: (index: number) => string }>> = {
  heading: { is: /^#{1,6} /, put: () => '## ' },
  bullets: { is: /^[-*] /, put: () => '- ' },
  numbers: { is: /^\d+\. /, put: (index) => `${index + 1}. ` },
  quote: { is: /^> ?/, put: () => '> ' },
};

/** Puts the signs around what is marked, or before its lines, and takes them away where they are already. */
export function turn(what: Turn, all: string, start: number, end: number): Edit {
  const marked = all.slice(start, end);
  const around = AROUND[what];
  if (around !== undefined) return within(all, start, end, around.sign, around.empty);
  if (what === 'source') {
    if (!marked.includes('\n')) return within(all, start, end, '`', 'code');
    const text = `\`\`\`\n${marked.replace(/\n$/, '')}\n\`\`\`\n`;
    return { from: start, to: end, text, select: [start + 4, start + text.length - 5] };
  }
  if (what === 'link') {
    const isAddress = /^https?:\/\/\S+$/.test(marked);
    const words = isAddress || marked === '' ? 'words' : marked;
    const address = isAddress ? marked : 'https://';
    const text = `[${words}](${address})`;
    // What is still to be written is marked.
    const at = isAddress || marked === '' ? start + 1 : start + words.length + 3;
    return { from: start, to: end, text, select: [at, at + (isAddress || marked === '' ? words.length : address.length)] };
  }
  const lines = LINES[what];
  if (lines === undefined) return { from: start, to: end, text: marked, select: [start, end] };
  const from = all.lastIndexOf('\n', start - 1) + 1;
  // A last line that is marked only up to its beginning is not meant.
  const last = end > start && all[end - 1] === '\n' ? end - 1 : end;
  const stop = all.indexOf('\n', last);
  const to = stop === -1 ? all.length : stop;
  const before = all.slice(from, to).split('\n');
  const isSo = before.every((line) => lines.is.test(line));
  const other = Object.values(LINES).map(({ is }) => is);
  const text = before
    .map((line, index) => {
      if (isSo) return line.replace(lines.is, '');
      const bare = other.reduce((left, is) => left.replace(is, ''), line);
      return `${lines.put(index)}${bare}`;
    })
    .join('\n');
  const end2 = from + text.length;
  return { from, to, text, select: before.length === 1 ? [end2, end2] : [from, end2] };
}

function within(all: string, start: number, end: number, sign: string, empty: string): Edit {
  const { length } = sign;
  const marked = all.slice(start, end);
  if (all.slice(start - length, start) === sign && all.slice(end, end + length) === sign) {
    return { from: start - length, to: end + length, text: marked, select: [start - length, end - length] };
  }
  if (marked.length > 2 * length && marked.startsWith(sign) && marked.endsWith(sign)) {
    const text = marked.slice(length, -length);
    return { from: start, to: end, text, select: [start, start + text.length] };
  }
  // Spaces at the ends stay outside, as the signs do not work before them.
  const [, left = '', words = '', right = ''] = /^(\s*)([\s\S]*?)(\s*)$/.exec(marked) ?? [];
  const inside = words === '' ? empty : words;
  const at = start + left.length + length;
  return { from: start, to: end, text: `${left}${sign}${inside}${sign}${right}`, select: [at, at + inside.length] };
}
