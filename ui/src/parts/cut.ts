/** A part of a picture, in its own points. */
export interface Rect {
  x: number;
  y: number;
  width: number;
  height: number;
}
export interface Size {
  width: number;
  height: number;
}
/** Which edges are pulled: "n", "se" and so on. */
export type Edge = 'n' | 's' | 'e' | 'w' | 'ne' | 'nw' | 'se' | 'sw';

const within = (value: number, low: number, high: number): number => Math.max(low, Math.min(high, value));

/** The largest part of a shape there is, from the middle. Without a shape it is all of it. */
export function largest({ width, height }: Size, ratio: number | null): Rect {
  if (ratio === null) return { x: 0, y: 0, width, height };
  const wide = Math.min(width, height * ratio);
  const high = wide / ratio;
  return { x: (width - wide) / 2, y: (height - high) / 2, width: wide, height: high };
}

export const move = (rect: Rect, dx: number, dy: number, all: Size): Rect => ({
  ...rect,
  x: within(rect.x + dx, 0, all.width - rect.width),
  y: within(rect.y + dy, 0, all.height - rect.height),
});

/**
 * Pulls at an edge or a corner. The one across from it stays where it is, and
 * with a shape the other side follows.
 */
export function pull(rect: Rect, edge: Edge, dx: number, dy: number, all: Size, ratio: number | null): Rect {
  const least = Math.min(16, all.width, all.height);
  const isLeft = edge.includes('w');
  const isUp = edge.includes('n');
  const right = rect.x + rect.width;
  const bottom = rect.y + rect.height;
  const roomX = isLeft ? right : all.width - rect.x;
  const roomY = isUp ? bottom : all.height - rect.y;
  let width = isLeft ? rect.width - dx : edge.includes('e') ? rect.width + dx : rect.width;
  let height = isUp ? rect.height - dy : edge.includes('s') ? rect.height + dy : rect.height;
  if (ratio === null) {
    width = within(width, least, roomX);
    height = within(height, least, roomY);
  } else {
    // It follows whichever way it is pulled further.
    const isWider = Math.abs(width - rect.width) >= Math.abs(height - rect.height) * ratio;
    width = within(isWider ? width : height * ratio, Math.max(least, least * ratio), Math.min(roomX, roomY * ratio));
    height = width / ratio;
  }
  return { x: isLeft ? right - width : rect.x, y: isUp ? bottom - height : rect.y, width, height };
}

/** Where the same part is once the picture has been turned to the right by a quarter. */
export const turned = (rect: Rect, all: Size): Rect => ({ x: all.height - rect.y - rect.height, y: rect.x, width: rect.height, height: rect.width });

/** In whole points, and never past the picture's ends. */
export function whole(rect: Rect, all: Size): Rect {
  const x = Math.round(rect.x);
  const y = Math.round(rect.y);
  return { x, y, width: Math.max(1, Math.min(all.width - x, Math.round(rect.width))), height: Math.max(1, Math.min(all.height - y, Math.round(rect.height))) };
}

/** The kinds a browser can write again. Of any other the picture is sent as it is. */
const KINDS: Record<string, string> = { png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg', webp: 'image/webp' };
export const kindOf = ({ name, type = '' }: { name: string; type?: string }): string | null =>
  Object.values(KINDS).includes(type) ? type : type === '' ? (KINDS[name.split('.').at(-1)?.toLowerCase() ?? ''] ?? null) : null;
