import { createContext, use, useCallback, useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import type { Asked } from '../answer';
import type { ChartBlock, RelatedBlock, StatsBlock, TableBlock, TalkBlock } from '../protocol';
import { isEnded } from '../session';
import { heightOf, keepHeight } from './heights';
import { onAll } from './print';
import { WhereContext } from './where';

export type PartBlock = TableBlock | RelatedBlock | StatsBlock | ChartBlock | TalkBlock;

interface Around {
  /** Whether it is near enough to be seen for its questions to be worth asking. */
  near: boolean;
  /** Something is there to be seen, be it that it could not be had. */
  arrived: () => void;
}
const AroundContext = createContext<Around>({ near: true, arrived: () => {} });

/** How far below the window a part is asked for, so that it is mostly there when one comes to it. */
const AHEAD = 400;

/**
 * The place of something that loads by itself. It is asked for once it comes
 * near to being seen, and until it is there its place is kept as high as it
 * was the last time.
 *
 * @param guess How high it may be when it was never seen.
 */
export function Part({ block, guess, bones, children }: { block: PartBlock; guess: number; bones: ReactNode; children: ReactNode }) {
  const { kind } = use(WhereContext);
  const place = useRef<HTMLDivElement>(null);
  const [seen, setSeen] = useState(false);
  const [near, setNear] = useState(false);
  const [room, setRoom] = useState(guess);
  const [isThere, setThere] = useState(false);
  const arrived = useCallback(() => setThere(true), []);
  const name = `${kind} ${block.id}`;
  useLayoutEffect(() => {
    const box = place.current;
    if (box === null) return;
    setRoom(heightOf(name, box.clientWidth) ?? guess);
    const watch = new IntersectionObserver(
      (entries) => {
        const isNear = entries.at(-1)?.isIntersecting === true;
        setNear(isNear);
        if (isNear) setSeen(true);
      },
      // What scrolls is the screen and not the window, and only of that is the room beneath counted.
      { root: box.closest('[data-scroller], [data-scrolls]'), rootMargin: `${AHEAD}px` },
    );
    watch.observe(box);
    return () => watch.disconnect();
  }, [name, guess]);
  useEffect(() => onAll(() => setSeen(true)), []);
  useEffect(() => {
    const box = place.current;
    if (!isThere || box === null) return;
    const watch = new ResizeObserver(() => {
      // The card itself, and not the room it is given beside a higher one.
      const own = box.firstElementChild;
      if (own !== null && own.clientHeight > 0) keepHeight(name, box.clientWidth, own.clientHeight);
    });
    watch.observe(box);
    if (box.firstElementChild !== null) watch.observe(box.firstElementChild);
    return () => watch.disconnect();
  }, [isThere, name]);
  return (
    <div ref={place} className={`part ${block.wide === true ? 'wide' : ''}`} {...(block.anchor === undefined ? {} : { 'data-anchor': block.anchor, tabIndex: -1, role: 'group', 'aria-label': block.title })} style={{ minHeight: isThere ? undefined : room }}>
      <AroundContext value={{ near, arrived }}>{seen ? children : bones}</AroundContext>
    </div>
  );
}

/**
 * What every part does with its answer: it says that it is there, and asks
 * for it again every so many seconds. Nobody sees it while the tab is
 * hidden or the part far away: then it waits, and is asked for at once when
 * that is over.
 */
export function useFresh(asked: Pick<Asked<unknown>, 'again' | 'busy' | 'answer' | 'stale' | 'error'>, every: number | undefined): void {
  const { near, arrived } = use(AroundContext);
  const again = useRef(asked.again);
  again.current = asked.again;
  /** When it was last brought up to date, or tried to be. */
  const at = useRef(0);
  const { busy, answer, stale, error } = asked;
  // Every answer is a new one, and so is each failure's time.
  const [round, setRound] = useState(0);
  useEffect(() => {
    at.current = Date.now();
  }, [answer, stale, error]);
  const isThere = answer !== null || error !== null;
  useLayoutEffect(() => {
    if (isThere) arrived();
  }, [isThere, arrived]);
  const waits = every === undefined || !near || busy || answer === null || error !== null;
  useEffect(() => {
    if (waits || every === undefined) return;
    let timer: ReturnType<typeof setTimeout> | undefined;
    const plan = () => {
      clearTimeout(timer);
      if (document.hidden) return;
      timer = setTimeout(ask, Math.max(0, at.current + every * 1000 - Date.now()));
    };
    const ask = () => {
      at.current = Date.now();
      if (!isEnded()) again.current(true);
      setRound((before) => before + 1);
    };
    plan();
    document.addEventListener('visibilitychange', plan);
    return () => {
      clearTimeout(timer);
      document.removeEventListener('visibilitychange', plan);
    };
  }, [waits, every, round]);
}
