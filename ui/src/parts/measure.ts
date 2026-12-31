let pen: CanvasRenderingContext2D | null | undefined;
const lengths = new Map<string, number>();

/** How long words are on one line, in the panel's letters of this size. */
export function lengthOf(text: string, size = 12): number {
  const name = `${size} ${text}`;
  const before = lengths.get(name);
  if (before !== undefined) return before;
  if (pen === undefined) pen = typeof CanvasRenderingContext2D === 'undefined' ? null : document.createElement('canvas').getContext('2d');
  if (pen !== null) pen.font = `${size}px ${getComputedStyle(document.body).fontFamily}`;
  const length = pen?.measureText(text).width ?? text.length * size * 0.535;
  if (lengths.size > 5000) lengths.clear();
  lengths.set(name, length);
  return length;
}
