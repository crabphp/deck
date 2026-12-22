import { useId, type ReactNode } from 'react';
import { useHidden } from '../form/context';
import { ListPart } from '../list/ListPart';
import { MarkOf } from '../Marks';
import { Trouble } from '../parts/Trouble';
import type { AsideBlock, Block, ChartBlock, ColumnsBlock, NoteBlock, SectionBlock, StatsBlock } from '../protocol';
import { DateTime, Select, Textarea, TextInput, Toggle } from './Inputs';
import { Code, Icon, Image, Text } from './Shows';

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
      return <ListPart block={block} />;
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

function Grid({ columns, children }: { columns: number | 'auto'; children: ReactNode }) {
  return (
    <div className="fits">
      <div className="grid" data-columns={columns}>
        {children}
      </div>
    </div>
  );
}

/** A card, with its title when it has one. */
function Card({ title, children }: { title: string | undefined; children: ReactNode }) {
  const id = useId();
  return (
    <section className="card" {...(title === undefined ? {} : { 'aria-labelledby': id })}>
      {title !== undefined && (
        <div className="head">
          <h2 id={id}>{title}</h2>
        </div>
      )}
      <div className="body">{children}</div>
    </section>
  );
}

function Section({ block }: { block: SectionBlock }) {
  if (useHidden(block.id)) return null;
  const inside = (
    <Grid columns={block.columns ?? 1}>
      <Blocks blocks={block.in} />
    </Grid>
  );
  if (block.closed !== true || block.title === undefined) return <Card title={block.title}>{inside}</Card>;
  return (
    <details className="card">
      <summary>
        <h2>{block.title}</h2>
        <MarkOf mark="chevron" />
      </summary>
      <div className="body">{inside}</div>
    </details>
  );
}

function Columns({ block }: { block: ColumnsBlock }) {
  if (useHidden(block.id)) return null;
  return (
    <Grid columns={block.columns}>
      <Blocks blocks={block.in} />
    </Grid>
  );
}

function Aside({ block }: { block: AsideBlock }) {
  if (useHidden(block.id)) return null;
  return (
    <Card title={block.title}>
      <Grid columns="auto">
        <Blocks blocks={block.in} />
      </Grid>
    </Card>
  );
}

function Note({ block }: { block: NoteBlock }) {
  if (useHidden(block.id)) return null;
  return <p className={`note ${block.color ?? 'gray'}`}>{block.text}</p>;
}

/** What loads when it comes into view. The steps that build these draw them. */
function Later({ block }: { block: StatsBlock | ChartBlock }) {
  return (
    <Card title={block.title}>
      <Trouble mark="empty" title="This part is not drawn yet" />
    </Card>
  );
}

const STANDS: ReadonlySet<Block['is']> = new Set(['section', 'aside', 'note', 'table', 'related', 'stats', 'chart']);
const stands = (block: Block): boolean => STANDS.has(block.is) || (block.is === 'columns' && block.in.some(stands));

/** The blocks of a whole screen: what does not stand by itself shares a card with what is beside it. */
export function Cards({ blocks }: { blocks: Block[] }) {
  const cards: { loose: boolean; blocks: Block[] }[] = [];
  for (const block of blocks) {
    const loose = !stands(block);
    const before = cards.at(-1);
    if (loose && before?.loose === true) before.blocks.push(block);
    else cards.push({ loose, blocks: [block] });
  }
  return cards.map((card, index) =>
    card.loose ? (
      <Card key={index} title={undefined}>
        <Grid columns={1}>
          <Blocks blocks={card.blocks} />
        </Grid>
      </Card>
    ) : (
      <Blocks key={index} blocks={card.blocks} />
    ),
  );
}
