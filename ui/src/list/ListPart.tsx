import { use } from 'react';
import { amend, kept, useKept } from '../address';
import { More } from '../part/More';
import { Part } from '../part/Part';
import { WhereContext } from '../part/where';
import type { RelatedBlock, TableBlock } from '../protocol';
import { Bones } from './Bones';
import { List } from './List';

/**
 * A list inside a screen. What it is set to is kept in the history beside
 * the address, which is the screen's own: so it is as it was after going
 * back, and each sorting is no step of its own to go back through.
 */
export function ListPart({ block }: { block: RelatedBlock | TableBlock }) {
  const { place, query } = use(WhereContext);
  const list = useKept()?.lists?.[block.id];
  const bones = (
    <div className="card list">
      <div className="head">
        <h2>{block.title}</h2>
      </div>
      <Bones rows={3} />
    </div>
  );
  return (
    <Part block={block} guess={block.height ?? 240} bones={bones}>
      <List
        id={`list-${block.id}`}
        label={block.title}
        source={`/part?${query}&id=${encodeURIComponent(block.id)}&`}
        place={{ ...place, part: block.id }}
        every={block.every}
        more={<More block={block} />}
        query={list?.query ?? ''}
        trail={list?.trail ?? []}
        set={(next, options = {}) => amend({ lists: { ...kept().lists, [block.id]: { query: next, trail: options.trail ?? [] } } })}
      />
    </Part>
  );
}
