import { useEffect, useRef, useState, type ReactNode } from 'react';
import { linkTo } from '../address';
import { root } from '../api';
import { MarkOf } from '../Marks';
import type { Value } from '../protocol';

/** An address within the panel is gone to without loading everything again. */
function linkOf(address: string) {
  return address.startsWith(root()) ? linkTo(address.slice(root().length - 1)) : { href: address };
}

/**
 * A value in words, with all that is said about it.
 *
 * @param inLink Whether it stands in a link already: then it is none itself, and is reached with that.
 */
export function ValueText({ value, inLink = false, children }: { value: Value; inLink?: boolean; children?: ReactNode }) {
  let shown = children ?? value.text;
  if (value.icon !== undefined && children === undefined) {
    shown = (
      <>
        <MarkOf mark={value.icon} />
        <span>{shown}</span>
      </>
    );
  }
  const iconed = value.icon !== undefined && children === undefined ? 'iconed' : '';
  if (value.badge !== undefined) shown = <span className={`badge ${value.badge}`}>{shown}</span>;
  else if (value.color !== undefined || iconed !== '') {
    shown = <span className={`${iconed} ${value.color === undefined ? '' : `toned ${value.color}`}`.trim()}>{shown}</span>;
  }
  const links = value.link !== undefined && !inLink;
  if (links) shown = <a {...linkOf(value.link ?? '')}>{shown}</a>;
  return (
    <>
      <Tip tip={value.tip} reachable={!links && !inLink}>
        {shown}
      </Tip>
      {value.copy !== undefined && <Copy text={value.copy} />}
    </>
  );
}

/** More words, for whoever points at a value, comes to it by keyboard, or has it read out. */
function Tip({ tip, reachable, children }: { tip: string | undefined; reachable: boolean; children: ReactNode }) {
  if (tip === undefined) return children;
  return (
    <span data-tip={tip} {...(reachable ? { tabIndex: 0 } : {})}>
      {children}
      <span className="sr-only"> ({tip})</span>
    </span>
  );
}

export function Copy({ text }: { text: string }) {
  const [said, say] = useState<'Copy' | 'Copied' | 'Could not copy'>('Copy');
  const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
  useEffect(() => () => clearTimeout(timer.current), []);
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(text);
      say('Copied');
    } catch {
      say('Could not copy');
    }
    clearTimeout(timer.current);
    timer.current = setTimeout(() => say('Copy'), 2000);
  };
  return (
    <button type="button" className={`plain copy ${said === 'Copied' ? 'done' : ''}`} onClick={() => void copy()} {...(said === 'Copy' ? {} : { 'data-tip': said })}>
      <MarkOf mark={said === 'Copied' ? 'yes' : said === 'Copy' ? 'copy' : 'no'} />
      <span className="sr-only" aria-live="polite">
        {said}
      </span>
    </button>
  );
}
