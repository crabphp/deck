import { createContext, use, useEffect, useRef, useState } from 'react';
import { amend, kept, useKept } from '../address';
import type { RelatedBlock, TableBlock } from '../protocol';
import { Bones } from './Bones';
import { List } from './List';

/** The address of the screen a part stands on, which says whose part it is. */
export const ScreenPath = createContext('');

/**
 * A list inside a screen, asked for when it comes near to being seen. What
 * it is set to is kept in the history beside the address, which is the
 * screen's own: so it is as it was after going back, and each sorting is no
 * step of its own to go back through.
 */
export function ListPart({ block }: { block: RelatedBlock | TableBlock }) {
  const path = use(ScreenPath);
  const [seen, setSeen] = useState(false);
  const place = useRef<HTMLDivElement>(null);
  const list = useKept()?.lists?.[block.id];
  useEffect(() => {
    if (seen || place.current === null) return;
    const watch = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) setSeen(true);
      },
      { rootMargin: '300px' },
    );
    watch.observe(place.current);
    return () => watch.disconnect();
  }, [seen]);
  if (!seen) {
    return (
      <div ref={place} className="card list">
        <div className="head">
          <h2>{block.title}</h2>
        </div>
        <Bones rows={3} />
      </div>
    );
  }
  const [, , resource = '', key = ''] = path.split('/');
  const whose = new URLSearchParams({ resource: decodeURIComponent(resource), key: decodeURIComponent(key), id: block.id });
  return (
    <List
      id={`list-${block.id}`}
      label={block.title}
      source={`/part?${whose}&`}
      place={{ resource: decodeURIComponent(resource), owner: decodeURIComponent(key), part: block.id }}
      query={list?.query ?? ''}
      trail={list?.trail ?? []}
      set={(query, options = {}) => amend({ lists: { ...kept().lists, [block.id]: { query, trail: options.trail ?? [] } } })}
    />
  );
}
