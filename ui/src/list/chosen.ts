import { useCallback, useRef, useState } from 'react';
import type { Target } from '../act/doing';

export interface ChosenRows {
  targets: Target[];
  has: (key: string) => boolean;
  /** @param isRange Whether all from the one chosen last up to this one are meant. */
  turn: (target: Target, on: boolean, isRange: boolean, page: Target[]) => void;
  turnAll: (page: Target[], on: boolean) => void;
  clear: () => void;
  drop: (keys: string[]) => void;
}

/** The rows that are chosen, by their names too, as one may be on another page by then. */
export function useChosen(): ChosenRows {
  const [chosen, choose] = useState<ReadonlyMap<string, Target>>(new Map());
  const last = useRef<string | null>(null);
  const put = useCallback((targets: Target[], on: boolean) => {
    choose((before) => {
      const next = new Map(before);
      for (const target of targets) on ? next.set(target.key, target) : next.delete(target.key);
      return next;
    });
  }, []);
  return {
    targets: [...chosen.values()],
    has: (key) => chosen.has(key),
    turn: (target, on, isRange, page) => {
      const from = page.findIndex(({ key }) => key === last.current);
      const to = page.findIndex(({ key }) => key === target.key);
      last.current = target.key;
      put(isRange && from !== -1 && to !== -1 ? page.slice(Math.min(from, to), Math.max(from, to) + 1) : [target], on);
    },
    turnAll: put,
    clear: () => choose(new Map()),
    drop: (keys) => choose((before) => new Map([...before].filter(([key]) => !keys.includes(key)))),
  };
}
