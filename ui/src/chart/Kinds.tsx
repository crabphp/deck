import { useState, type CSSProperties, type KeyboardEvent, type PointerEvent } from 'react';
import { linkProps } from '../act/Acts';
import type { Chart } from '../protocol';
import { said } from './scale';

const largestOf = (values: (number | null)[]): number => Math.max(...values.map((value) => Math.abs(value ?? 0)), 0) || 1;

/** One bar for each label, with its number at the end. One that leads somewhere is a link as a whole. */
export function Rank({ chart }: { chart: Chart }) {
  const [series] = chart.series;
  const values = series?.values ?? [];
  const largest = largestOf(values);
  return (
    <ul className="rank" aria-label={chart.title}>
      {chart.labels.map((label, at) => {
        const inside = (
          <>
            <span>{label}</span>
            <i aria-hidden="true">
              <i style={{ width: `${(Math.abs(values[at] ?? 0) / largest) * 100}%` }} />
            </i>
            <b>{said(series, at)}</b>
          </>
        );
        const link = chart.links?.[at];
        return <li key={at}>{link === null || link === undefined ? <div>{inside}</div> : <a {...linkProps(link)}>{inside}</a>}</li>;
      })}
    </ul>
  );
}

/** What part of the whole each label is. What is very little is still seen. */
export function Share({ chart }: { chart: Chart }) {
  const [series] = chart.series;
  const values = (series?.values ?? []).map((value) => Math.max(0, value ?? 0));
  const all = values.reduce((sum, value) => sum + value, 0) || 1;
  const parts = chart.labels.map((label, at) => ({ label, at, part: (values[at] ?? 0) / all })).sort((one, other) => other.part - one.part);
  const inked = (place: number): CSSProperties => ({ opacity: Math.max(0.2, 1 - place * 0.16) });
  return (
    <div className="share">
      <div className="whole" aria-hidden="true">
        {parts.map(({ at, part }, place) => part > 0 && <i key={at} style={{ ...inked(place), flexGrow: Math.max(part, 0.012) }} />)}
      </div>
      <ul aria-label={chart.title}>
        {parts.map(({ label, at }, place) => (
          <li key={at}>
            <i style={inked(place)} aria-hidden="true" />
            {label} <b>{said(series, at)}</b>
          </li>
        ))}
      </ul>
    </div>
  );
}

/** Boxes that are the darker the more. The arrow keys go through them, and what is gone to is read out. */
export function Heat({ chart }: { chart: Chart }) {
  const [at, setAt] = useState<{ row: number; column: number; isRead: boolean } | null>(null);
  const { labels, series } = chart;
  const largest = largestOf(series.flatMap(({ values }) => values));
  const every = Math.max(1, Math.round(labels.length / 4));
  const point = (event: PointerEvent) => {
    const box = event.target instanceof Element ? event.target.closest<HTMLElement>('[data-at]') : null;
    const [row, column] = (box?.dataset.at ?? '').split(' ').map(Number);
    setAt(row === undefined || column === undefined || box === null ? null : { row, column, isRead: false });
  };
  const keys = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && at !== null) {
      event.stopPropagation();
      setAt(null);
      return;
    }
    const [down, right] = { ArrowUp: [-1, 0], ArrowDown: [1, 0], ArrowLeft: [0, -1], ArrowRight: [0, 1] }[event.key] ?? [0, 0];
    if ((down === 0 && right === 0) || event.ctrlKey || event.metaKey || event.altKey) return;
    event.preventDefault();
    const within = (to: number, count: number) => Math.max(0, Math.min(count - 1, to));
    setAt({ row: within(at === null ? 0 : at.row + (down ?? 0), series.length), column: within(at === null ? 0 : at.column + (right ?? 0), labels.length), isRead: true });
  };
  const now = at === null ? undefined : series[at.row];
  const words = at === null || now === undefined ? '' : `${now.name} ${labels[at.column]}: ${said(now, at.column)}`;
  const grid: CSSProperties = { gridTemplateColumns: `max-content repeat(${labels.length}, minmax(0, 1fr))` };
  return (
    <div
      className="heat"
      style={grid}
      tabIndex={0}
      role="group"
      aria-roledescription="chart"
      aria-label={`${chart.title}. The arrow keys read out its values.`}
      onKeyDown={keys}
      onPointerMove={point}
      onPointerDown={point}
      onPointerLeave={() => setAt(null)}
      onBlur={() => setAt(null)}
    >
      {series.map(({ name, values }, row) => [
        <span key={name} aria-hidden="true">
          {name.slice(0, 3)}
        </span>,
        ...labels.map((_, column) => {
          const value = values[column];
          const isAt = at?.row === row && at.column === column;
          // What little there is is seen better than it would be by its share alone.
          const part = value === null || value === undefined ? 0 : Math.round(6 + 94 * (Math.abs(value) / largest) ** 0.85);
          return <i key={`${name} ${column}`} data-at={`${row} ${column}`} className={isAt ? 'at' : ''} aria-hidden="true" style={{ backgroundColor: `color-mix(in oklab, var(--ink-one) ${part}%, var(--card))` }} />;
        }),
      ])}
      <span aria-hidden="true" />
      {labels.map((label, column) => (column % every === 0 ? <span key={column} className="under" aria-hidden="true" style={{ gridColumn: `span ${Math.min(every, labels.length - column)}` }}>{label}</span> : null))}
      {at !== null && now !== undefined && (
        <div className={`values ${at.column > labels.length / 2 ? 'before' : ''}`} aria-hidden="true" style={{ gridRow: at.row + 1, gridColumn: at.column + 2 }}>
          <p>
            {now.name} {labels[at.column]}
          </p>
          <strong>{said(now, at.column)}</strong>
        </div>
      )}
      <span className="sr-only" role="status">
        {at?.isRead === true ? words : ''}
      </span>
    </div>
  );
}
