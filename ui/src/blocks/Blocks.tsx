import { useId } from 'react';
import { useHidden } from '../form/context';
import type { AsideBlock, Block, ChartBlock, ColumnsBlock, NoteBlock, RelatedBlock, SectionBlock, StatsBlock, TableBlock } from '../protocol';
import { DateTime, Select, Textarea, TextInput, Toggle } from './Inputs';
import { Code, Icon, Image, Text } from './Shows';
import { colorClass } from './Value';

export function Blocks({ blocks }: { blocks: Block[] }) {
  // Which blocks a screen has never changes while it is open, so their place is a good key.
  return blocks.map((block, index) => <One key={index} block={block} />);
}

function One({ block }: { block: Block }) {
  switch (block.is) {
    case 'section':
      return <Section block={block} />;
    case 'columns':
      return <Columns block={block} />;
    case 'aside':
      return <Aside block={block} />;
    case 'note':
      return <Note block={block} />;
    case 'text':
      return <Text block={block} />;
    case 'image':
      return <Image block={block} />;
    case 'icon':
      return <Icon block={block} />;
    case 'code':
      return <Code block={block} />;
    case 'text-input':
      return <TextInput block={block} />;
    case 'textarea':
      return <Textarea block={block} />;
    case 'select':
      return <Select block={block} />;
    case 'toggle':
      return <Toggle block={block} />;
    case 'date-time':
      return <DateTime block={block} />;
    case 'table':
    case 'related':
    case 'stats':
    case 'chart':
      return <Later block={block} />;
    default:
      return unknown(block);
  }
}

/** A block added to the PHP and not here does not compile. */
function unknown(block: never): never {
  throw new Error(`There is no block "${(block as { is: string }).is}".`);
}

function Section({ block }: { block: SectionBlock }) {
  const title = useId();
  if (useHidden(block.id)) return null;
  const inside = (
    <div className="grid" data-columns={block.columns ?? 1}>
      <Blocks blocks={block.in} />
    </div>
  );
  if (block.title === undefined) return <section>{inside}</section>;
  if (block.closed === true) {
    return (
      <details className="closed">
        <summary>
          <h2>{block.title}</h2>
        </summary>
        {inside}
      </details>
    );
  }
  return (
    <section aria-labelledby={title}>
      <h2 id={title}>{block.title}</h2>
      {inside}
    </section>
  );
}

function Columns({ block }: { block: ColumnsBlock }) {
  if (useHidden(block.id)) return null;
  return (
    <div className="grid" data-columns={block.columns}>
      <Blocks blocks={block.in} />
    </div>
  );
}

function Aside({ block }: { block: AsideBlock }) {
  const title = useId();
  if (useHidden(block.id)) return null;
  return (
    <section {...(block.title === undefined ? {} : { 'aria-labelledby': title })}>
      {block.title !== undefined && <h2 id={title}>{block.title}</h2>}
      <Blocks blocks={block.in} />
    </section>
  );
}

function Note({ block }: { block: NoteBlock }) {
  if (useHidden(block.id)) return null;
  return <p className={`note ${colorClass(block.color)}`}>{block.text}</p>;
}

/** What loads when it comes into view. The steps that build these draw them. */
function Later({ block }: { block: TableBlock | RelatedBlock | StatsBlock | ChartBlock }) {
  return (
    <section>
      {block.title !== undefined && <h2>{block.title}</h2>}
      <p className="empty">This part is not drawn yet.</p>
    </section>
  );
}
