import type { ReactNode } from 'react';
import type { CodeBlock, IconBlock, ImageBlock, TextBlock } from '../protocol';
import { Copy, MarkOf, ValueText } from './Value';

type Showing = TextBlock | ImageBlock | IconBlock | CodeBlock;

function Item({ block, children }: { block: Showing; children: ReactNode }) {
  return (
    <dl className="item">
      <dt>{block.label}</dt>
      <dd>{block.value === null ? <span className="faint">{block.placeholder ?? '—'}</span> : children}</dd>
      {block.help !== undefined && <dd className="muted">{block.help}</dd>}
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
  return (
    <Item block={block}>
      {value !== null && (
        <ValueText value={value}>
          {value.icon === undefined ? undefined : (
            <>
              <MarkOf mark={value.icon} color={value.color} />
              <span className="sr-only">{value.text}</span>
            </>
          )}
        </ValueText>
      )}
    </Item>
  );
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
    <Item block={block}>
      {value !== null && (
        <>
          <pre tabIndex={0} role="region" aria-label={block.label}>
            <code>{value.text}</code>
          </pre>
          {value.copy !== undefined && <Copy text={value.copy} />}
        </>
      )}
    </Item>
  );
}
