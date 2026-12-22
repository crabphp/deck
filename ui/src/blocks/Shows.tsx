import type { MouseEvent, ReactNode } from 'react';
import { go } from '../address';
import { root } from '../api';
import { IconOf } from '../Marks';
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
  if (value?.html !== undefined) {
    return (
      <Item block={block} wide>
        {/* PHP made every tag of it, and what people wrote is only text in them. */}
        <div className="prose" onClick={follow} dangerouslySetInnerHTML={{ __html: value.html }} />
      </Item>
    );
  }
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

/** A link in Markdown to the panel's own screens leads there as any other does, and one elsewhere is opened beside the panel. */
function follow(event: MouseEvent<HTMLDivElement>): void {
  const link = event.target instanceof Element ? event.target.closest('a') : null;
  if (link === null || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
  if (link.origin === location.origin && link.pathname.startsWith(root())) {
    event.preventDefault();
    go(`/${link.pathname.slice(root().length)}${link.search}${link.hash}`);
  } else if (/^https?:$/.test(link.protocol)) {
    event.preventDefault();
    window.open(link.href, '_blank', 'noopener');
  }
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
export function MarkAlone({ value }: { value: { text: string; icon?: string } }) {
  return value.icon === undefined ? (
    value.text
  ) : (
    <>
      <IconOf name={value.icon} />
      <span className="sr-only">{value.text}</span>
    </>
  );
}
