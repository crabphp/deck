import { useState, type ReactNode } from 'react';
import type { Color, Mark, Value } from '../protocol';

/** The shared look's name for each colour. */
const COLORS: Record<Color, string> = {
  gray: '',
  amber: 'accent',
  green: 'ok',
  orange: 'warn',
  red: 'danger',
  blue: 'info',
};

/** The shared look has no drawn icons: a mark is a character of its typeface. */
const MARKS: Partial<Record<Mark, string>> = {
  yes: '✓',
  no: '✗',
  info: 'i',
  warning: '!',
  star: '*',
  dot: '●',
  up: '▲',
  down: '▼',
};

export const colorClass = (color: Color | undefined): string => (color === undefined ? '' : COLORS[color]);

export function MarkOf({ mark, color }: { mark: Mark; color?: Color | undefined }) {
  return (
    <span className={`mark ${colorClass(color)}`} aria-hidden="true">
      {MARKS[mark]}
    </span>
  );
}

/** A value in words, with all that is said about it. */
export function ValueText({ value, children }: { value: Value; children?: ReactNode }) {
  let shown = children ?? value.text;
  if (value.badge !== undefined) shown = <span className={`badge ${colorClass(value.badge)}`}>{shown}</span>;
  else if (value.color !== undefined) shown = <span className={`toned ${colorClass(value.color)}`}>{shown}</span>;
  if (value.link !== undefined) shown = <a href={value.link}>{shown}</a>;
  if (value.icon !== undefined && children === undefined) {
    shown = (
      <>
        <MarkOf mark={value.icon} color={value.color} /> {shown}
      </>
    );
  }
  return (
    <>
      <Tip tip={value.tip} reachable={value.link === undefined}>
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
      <span>
        {children}
        <span className="sr-only"> ({tip})</span>
      </span>
    </span>
  );
}

export function Copy({ text }: { text: string }) {
  const [said, say] = useState('Copy');
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(text);
      say('Copied');
    } catch {
      say('Could not copy');
    }
    setTimeout(() => say('Copy'), 2000);
  };
  return (
    <button type="button" className="quiet copy" onClick={() => void copy()}>
      <span aria-live="polite">{said}</span>
    </button>
  );
}
