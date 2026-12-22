import type { ReactNode } from 'react';
import { MarkOf } from '../Marks';
import type { CodeBlock, IconBlock, ImageBlock, TextBlock } from '../protocol';
import { Copy, ValueText } from './Value';

type Showing = TextBlock | ImageBlock | IconBlock | CodeBlock;

function Item({ block, wide = false, children }: { block: Showing; wide?: boolean; children: ReactNode }) {
  return (
    <dl className={wide ? 'item wide' : 'item'}>
      <dt>{block.label}</dt>
      <dd>{block.value === null ? <span className="none">{block.placeholder ?? '—'}</span> : children}</dd>
      {block.help !== undefined && <dd className="help">{block.help}</dd>}
    </dl>
  );
}

export function Text({ block }: { block: TextBlock }) {
  const { value } = block;
  return (
    <Item block={block}>
      {value !== null && (
        <span className={block.big === true ? 'big' : 'words'}>
          <ValueText value={value}>{block.mono === true ? <code>{value.text}</code> : undefined}</ValueText>
        </span>
      )}
    </Item>
  );
}

export function Icon({ block }: { block: IconBlock }) {
  const { value } = block;
  return <Item block={block}>{value !== null && <ValueText value={value} />}</Item>;
}

export function Image({ block }: { block: ImageBlock }) {
  const { value } = block;
  return (
    <Item block={block}>
      {value !== null && (
        <ValueText value={value}>
          {/* An address that may not be shown is not sent, and what the picture is still is. */}
          {value.image === undefined ? undefined : <img src={value.image} alt={value.text} loading="lazy" />}
        </ValueText>
      )}
    </Item>
  );
}

export function Code({ block }: { block: CodeBlock }) {
  const { value } = block;
  return (
    <Item block={block} wide>
      {value !== null && (
        <div className="coded">
          <pre tabIndex={0} role="region" aria-label={block.label}>
            <code>{value.text}</code>
          </pre>
          {value.copy !== undefined && <Copy text={value.copy} />}
        </div>
      )}
    </Item>
  );
}

/** A mark in a list stands alone, and its word is said to whoever does not see it. */
export function MarkAlone({ value }: { value: { text: string; icon?: Parameters<typeof MarkOf>[0]['mark'] } }) {
  return value.icon === undefined ? (
    value.text
  ) : (
    <>
      <MarkOf mark={value.icon} />
      <span className="sr-only">{value.text}</span>
    </>
  );
}
