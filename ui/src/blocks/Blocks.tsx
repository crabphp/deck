import { useId, type ReactNode } from 'react';
import { useHidden } from '../form/context';
import { ListPart } from '../list/ListPart';
import { MarkOf } from '../Marks';
import type { AsideBlock, Block, ColumnsBlock, NoteBlock, SectionBlock } from '../protocol';
import { ChartPart } from '../chart/ChartPart';
import { StatsPart } from '../chart/StatsPart';
import { TalkPart } from '../part/TalkPart';
import { Named } from '../part/Named';
import { Acts } from '../act/Acts';
import { usePageTargets } from '../act/page';
import { DateInput } from './DateInput';
import { Radio, Select, Textarea, TextInput, Toggle } from './Inputs';
import { Markdown } from './Markdown';
import { Repeater } from './Repeater';
import { Code, Icon, Image, Text } from './Shows';
import { Upload } from './Upload';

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
    case 'date':
    case 'date-time':
      return <DateInput block={block} />;
    case 'markdown':
      return <Markdown block={block} />;
    case 'radio':
      return <Radio block={block} />;
    case 'upload':
      return <Upload block={block} />;
    case 'repeater':
      return <Repeater block={block} />;
    case 'table':
    case 'related':
      return <ListPart block={block} />;
    case 'stats':
      return <StatsPart block={block} />;
    case 'chart':
      return <ChartPart block={block} />;
    case 'talk':
      return <TalkPart block={block} />;
    default:
      return unknown(block);
  }
}

/** A block added to the PHP and not here does not compile. */
function unknown(block: never): never {
  throw new Error(`There is no block "${(block as { is: string }).is}".`);
}

export function Grid({ columns, children }: { columns: number | 'auto'; children: ReactNode }) {
  return (
    <div className="fits">
      <div className="grid" data-columns={columns}>
        {children}
      </div>
    </div>
  );
}

/** A card, with its title when it has one. */
function Card({ title, text, tools, className = '', children }: { title: string | undefined; text?: string | undefined; tools?: ReactNode; className?: string; children: ReactNode }) {
  const id = useId();
  return (
    <section className={`card ${className}`} {...(title === undefined ? {} : { 'aria-labelledby': id })}>
      {(title !== undefined || tools) && (
        <div className="head">
          {title === undefined ? <span /> : <Named id={id} title={title} text={text} />}
          {tools}
        </div>
      )}
      <div className="body">
        {title === undefined && text !== undefined && <p className="says">{text}</p>}
        {children}
      </div>
    </section>
  );
}

/** Whether a part holds one field alone, called what the part is called. */
const saysIt = ({ title, in: inside }: SectionBlock | AsideBlock): string => {
  const [only] = inside;
  return title !== undefined && inside.length === 1 && only !== undefined && 'label' in only && !('value' in only) && only.label === title ? 'says-it' : '';
};

function Section({ block }: { block: SectionBlock }) {
  const targets = usePageTargets();
  if (useHidden(block.id)) return null;
  const { actions = [] } = block;
  const tools = actions.length > 0 && (
    <div className="tools-end">
      <Acts acts={actions} at="page" targets={targets} most={3} />
    </div>
  );
  const inside =
    block.facts === true ? (
      <div className="facts">
        <Blocks blocks={block.in} />
      </div>
    ) : (
      <Grid columns={block.columns ?? 1}>
        <Blocks blocks={block.in} />
      </Grid>
    );
  if (block.closed !== true || block.title === undefined) {
    return (
      <Card title={block.title} text={block.text} tools={tools} className={`${saysIt(block)} ${block.facts === true ? 'of-facts' : ''}`}>
        {inside}
      </Card>
    );
  }
  return (
    <details className="card">
      <summary>
        <h2>{block.title}</h2>
        <MarkOf mark="chevron" />
      </summary>
      <div className="body">
        {block.text !== undefined && <p className="says">{block.text}</p>}
        {tools}
        {inside}
      </div>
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
    <Card title={block.title} className={saysIt(block)}>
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

/** Which of the blocks take half the width: parts that are not wide, unless one would be left alone beside a hole. */
export function halvesOf(blocks: (Block | undefined)[]): boolean[] {
  const isHalf = (block: Block | undefined) => block !== undefined && PARTS.has(block.is) && (block as { wide?: true }).wide !== true;
  const halves = blocks.map(isHalf);
  let run = 0;
  halves.forEach((half, index) => {
    run = half ? run + 1 : 0;
    if (run % 2 === 1 && halves[index + 1] !== true) halves[index] = false;
  });
  return halves;
}
const PARTS: ReadonlySet<Block['is']> = new Set(['table', 'related', 'stats', 'chart', 'talk']);
/** How many twelfths of a page's width a block is told to take. */
const spanOf = (block: Block | undefined): number | undefined => (block !== undefined && PARTS.has(block.is) ? (block as { span?: number }).span : undefined);

const STANDS: ReadonlySet<Block['is']> = new Set(['section', 'aside', 'note', 'table', 'related', 'stats', 'chart', 'talk']);
const stands = (block: Block): boolean => STANDS.has(block.is) || (block.is === 'columns' && block.in.some(stands));

/**
 * The blocks of a whole screen: what does not stand by itself shares a card with what is beside it.
 *
 * @param isGrid Whether its parts stand two beside each other where there is room.
 */
export function Cards({ blocks, isGrid = false }: { blocks: Block[]; isGrid?: boolean }) {
  const cards: { loose: boolean; blocks: Block[] }[] = [];
  for (const block of blocks) {
    const loose = !stands(block);
    const before = cards.at(-1);
    if (loose && before?.loose === true) before.blocks.push(block);
    else cards.push({ loose, blocks: [block] });
  }
  const drawn = cards.map((card, index) =>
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
  if (!isGrid) return drawn;
  const halves = halvesOf(cards.map(({ blocks: [block] }) => block));
  return (
    <div className="fits">
      <div className="parts">
        {drawn.map((card, index) => (
          <div key={index} className={`spot ${halves[index] === true ? '' : 'whole'}`} data-span={spanOf(cards[index]?.blocks[0])}>
            {card}
          </div>
        ))}
      </div>
    </div>
  );
}
