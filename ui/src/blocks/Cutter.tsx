import { useEffect, useLayoutEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { MarkOf } from '../Marks';
import { kindOf, largest, move, pull, turned, whole, type Edge, type Rect, type Size } from '../parts/cut';
import { Dialog } from '../parts/Dialog';
import type { Ratio } from '../protocol';

/** What is cut: a file of this machine's, or one the server has, by its address. */
export type Source = { file: File } | { name: string; address: string };

const EDGES: { edge: Edge; name: string }[] = [
  { edge: 'nw', name: 'top left corner' },
  { edge: 'n', name: 'top edge' },
  { edge: 'ne', name: 'top right corner' },
  { edge: 'e', name: 'right edge' },
  { edge: 'se', name: 'bottom right corner' },
  { edge: 's', name: 'bottom edge' },
  { edge: 'sw', name: 'bottom left corner' },
  { edge: 'w', name: 'left edge' },
];

/**
 * Cuts and turns a picture before it is sent. All of it is done here in the
 * browser: the server gets an ordinary file.
 *
 * @param done Given the picture's own file again when nothing was changed.
 */
export function Cutter({ source, shape, done, close }: { source: Source; shape: Ratio | null; done: (file: File) => void; close: () => void }) {
  const ratio = shape === null ? null : shape.width / shape.height;
  const [picture, setPicture] = useState<ImageBitmap | null>(null);
  const [turns, setTurns] = useState(0);
  const [rect, setRect] = useState<Rect | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const name = 'file' in source ? source.file.name : source.name;
  useEffect(() => {
    let isOpen = true;
    load(source).then(
      (loaded) => {
        if (!isOpen) return loaded.close();
        setPicture(loaded);
        setRect(largest(loaded, ratio));
      },
      () => isOpen && setError('This picture cannot be opened here.'),
    );
    return () => {
      isOpen = false;
    };
    // The dialog is made anew for each picture.
  }, []);
  const all: Size | null = picture === null ? null : turns % 2 === 0 ? { width: picture.width, height: picture.height } : { width: picture.height, height: picture.width };
  const turn = () => {
    if (all === null || rect === null) return;
    const next = { width: all.height, height: all.width };
    setTurns((turns + 1) % 4);
    setRect(ratio === null ? turned(rect, all) : largest(next, ratio));
  };
  const use = async () => {
    if (picture === null || rect === null || all === null || busy) return;
    const part = whole(rect, all);
    const isAll = turns === 0 && part.width === picture.width && part.height === picture.height;
    if (isAll && 'file' in source) return done(source.file);
    if (isAll) return close();
    setBusy(true);
    try {
      done(await cutOut(picture, turns, part, name, 'file' in source ? source.file.type : ''));
    } catch {
      setBusy(false);
      setError('This picture could not be cut. It may be too large for this browser.');
    }
  };
  const says = rect === null || all === null ? '' : `${whole(rect, all).width} × ${whole(rect, all).height}`;
  return (
    <Dialog title="Cut the picture" wide ready={picture !== null} close={close}>
      {picture !== null && rect !== null && all !== null ? (
        <>
          <Surface picture={picture} turns={turns} all={all} rect={rect} ratio={ratio} change={setRect} />
          <div className="cut-tools">
            <button type="button" className="button" onClick={turn}>
              <MarkOf mark="turn" />
              Turn
            </button>
            <button type="button" className="button" onClick={() => setRect(largest(all, ratio))}>
              {ratio === null ? 'All of it' : 'As large as it can be'}
            </button>
            <span className="muted" role="status">
              {says}
            </span>
          </div>
        </>
      ) : (
        error === null && (
          <div role="status" className="cutting">
            <span className="sr-only">Opening the picture</span>
            <span className="spin" />
          </div>
        )
      )}
      <div role="alert">{error !== null && <p className="note red">{error}</p>}</div>
      <div className="answers">
        {picture !== null && (
          <button type="button" className="button main" aria-disabled={busy} onClick={() => void use()}>
            {busy && <span className="spin" />}
            Use this
          </button>
        )}
        <button type="button" className="button" onClick={close}>
          Cancel
        </button>
      </div>
    </Dialog>
  );
}

/** The picture with what is kept of it bright. It is moved by its inside and pulled by its edges, with the arrow keys too. */
function Surface({ picture, turns, all, rect, ratio, change }: { picture: ImageBitmap; turns: number; all: Size; rect: Rect; ratio: number | null; change: (rect: Rect) => void }) {
  const box = useRef<HTMLDivElement>(null);
  const canvas = useRef<HTMLCanvasElement>(null);
  const [scale, setScale] = useState(0);
  const from = useRef<{ rect: Rect; x: number; y: number } | null>(null);
  useLayoutEffect(() => {
    const measure = () => {
      const room = box.current?.clientWidth ?? 0;
      // A small picture is made larger too, or its corners could not be told apart.
      setScale(Math.min(room / all.width, Math.max(180, innerHeight * 0.52) / all.height, 6));
    };
    measure();
    const watch = new ResizeObserver(measure);
    if (box.current !== null) watch.observe(box.current);
    return () => watch.disconnect();
  }, [all.width, all.height]);
  useLayoutEffect(() => {
    const surface = canvas.current;
    if (surface === null || scale === 0) return;
    const sharp = Math.min(devicePixelRatio, 2) * scale;
    surface.width = Math.max(1, Math.round(all.width * sharp));
    surface.height = Math.max(1, Math.round(all.height * sharp));
    const pen = surface.getContext('2d');
    if (pen !== null) drawTurned(pen, picture, turns, surface.width / all.width);
  }, [picture, turns, scale, all.width, all.height]);
  const edgeOf = (event: { target: EventTarget }): Edge | null => (event.target instanceof HTMLElement ? ((event.target.dataset.edge as Edge | undefined) ?? null) : null);
  const by = (edge: Edge | null, start: Rect, dx: number, dy: number) => change(edge === null ? move(start, dx, dy, all) : pull(start, edge, dx, dy, all, ratio));
  const grabbed = useRef<Edge | null>(null);
  const keys = (event: KeyboardEvent) => {
    const step = Math.max(1, Math.round(Math.max(all.width, all.height) / 100)) * (event.shiftKey ? 10 : 1);
    const way = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[event.key];
    if (way === undefined) return;
    event.preventDefault();
    by(edgeOf(event), rect, way[0] ?? 0, way[1] ?? 0);
  };
  const down = (event: PointerEvent<HTMLDivElement>) => {
    if (event.button !== 0) return;
    event.currentTarget.setPointerCapture(event.pointerId);
    grabbed.current = edgeOf(event);
    from.current = { rect, x: event.clientX, y: event.clientY };
  };
  const drag = (event: PointerEvent) => {
    if (from.current === null) return;
    by(grabbed.current, from.current.rect, (event.clientX - from.current.x) / scale, (event.clientY - from.current.y) / scale);
  };
  const end = () => {
    from.current = null;
  };
  return (
    <div ref={box} className="cutting">
      <div className="picture" style={{ width: all.width * scale, height: all.height * scale }}>
        <canvas ref={canvas} aria-hidden="true" />
        <div
          className="kept"
          role="group"
          aria-label="What is kept of the picture"
          style={{ left: rect.x * scale, top: rect.y * scale, width: rect.width * scale, height: rect.height * scale }}
          onPointerDown={down}
          onPointerMove={drag}
          onPointerUp={end}
          onPointerCancel={end}
          onKeyDown={keys}
        >
          <button type="button" className="middle" data-first aria-label="Move it with the arrow keys" />
          {EDGES.filter(({ edge }) => ratio === null || edge.length === 2).map(({ edge, name }) => (
            <button key={edge} type="button" className={`grip ${edge}`} data-edge={edge} aria-label={`Move the ${name} with the arrow keys`} />
          ))}
        </div>
      </div>
    </div>
  );
}

/** Draws the whole picture turned by so many quarters, with its corner at the surface's. */
function drawTurned(pen: CanvasRenderingContext2D, picture: ImageBitmap, turns: number, scale: number): void {
  const { width, height } = picture;
  pen.scale(scale, scale);
  if (turns === 1) pen.transform(0, 1, -1, 0, height, 0);
  if (turns === 2) pen.transform(-1, 0, 0, -1, width, height);
  if (turns === 3) pen.transform(0, -1, 1, 0, 0, width);
  pen.imageSmoothingQuality = 'high';
  pen.drawImage(picture, 0, 0);
}

async function cutOut(picture: ImageBitmap, turns: number, part: Rect, name: string, type: string): Promise<File> {
  const surface = document.createElement('canvas');
  surface.width = part.width;
  surface.height = part.height;
  const pen = surface.getContext('2d');
  if (pen === null) throw new Error('There is nothing to draw on.');
  pen.translate(-part.x, -part.y);
  drawTurned(pen, picture, turns, 1);
  const kind = kindOf({ name, type }) ?? 'image/png';
  const blob = await new Promise<Blob | null>((give) => surface.toBlob(give, kind, 0.92));
  if (blob === null) throw new Error('The picture could not be written.');
  // A browser that cannot write a kind writes a PNG, and then it is called one.
  const named = blob.type === kind ? name : `${name.replace(/\.[^.]*$/, '')}.${blob.type.split('/')[1]}`;
  return new File([blob], named, { type: blob.type });
}

async function load(source: Source): Promise<ImageBitmap> {
  if ('file' in source) return createImageBitmap(source.file, { imageOrientation: 'from-image' });
  const image = new Image();
  image.src = source.address;
  await image.decode();
  return createImageBitmap(image);
}
