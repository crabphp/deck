import { useLayoutEffect, useRef, useState } from 'react';
import { linkProps } from '../act/Acts';
import { IconOf, Icons } from '../Marks';
import { Coming, Filled, useFilled } from '../part/Filled';
import { Part } from '../part/Part';
import { Trouble } from '../parts/Trouble';
import type { Stat, Stats, StatsBlock } from '../protocol';

export function StatsPart({ block }: { block: StatsBlock }) {
  const bones = <Bones title={block.title} />;
  return (
    <Part block={block} guess={block.height ?? 168} bones={bones}>
      <Asked block={block} />
    </Part>
  );
}

function Asked({ block }: { block: StatsBlock }) {
  const asked = useFilled<Stats>(block);
  const { answer, error } = asked;
  if (answer === null && error === null) return <Bones title={block.title} />;
  return (
    <Icons icons={answer?.icons}>
      <Filled block={block} asked={asked} className="stats">
        {answer === null || answer.stats.length === 0 ? <Trouble mark="empty" title="Nothing to show yet" /> : <Numbers stats={answer.stats} />}
      </Filled>
    </Icons>
  );
}

function Bones({ title }: { title: string }) {
  return (
    <Coming title={title} className="stats">
      {[0, 1, 2].map((one) => (
        <div key={one}>
          <span className="bone label" />
          <span className="bone" />
        </div>
      ))}
    </Coming>
  );
}

const LEAST = 178;

/**
 * How many numbers stand beside each other: as many as there is room for,
 * unless with fewer the last line is fuller.
 */
export function columnsOf(count: number, width: number): number {
  const room = Math.max(width < 300 ? 1 : 2, Math.floor(width / LEAST));
  if (count <= room) return count;
  let best = room;
  const holes = (columns: number) => (columns - (count % columns)) % columns;
  for (let columns = room - 1; columns >= Math.max(2, room * 0.6); columns--) if (holes(columns) < holes(best)) best = columns;
  return best;
}

function Numbers({ stats }: { stats: Stat[] }) {
  const box = useRef<HTMLUListElement>(null);
  const [columns, setColumns] = useState(Math.min(4, stats.length));
  useLayoutEffect(() => {
    const measure = () => setColumns(columnsOf(stats.length, box.current?.clientWidth || 800));
    measure();
    const watch = new ResizeObserver(measure);
    if (box.current !== null) watch.observe(box.current);
    return () => watch.disconnect();
  }, [stats.length]);
  return (
    <div className="figures">
      <ul ref={box} style={{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }}>
        {stats.map((stat, index) => (
          <Figure key={index} stat={stat} />
        ))}
      </ul>
    </div>
  );
}

function Figure({ stat: { label, value, text, color, mark, trend, link } }: { stat: Stat }) {
  return (
    <li className={link === undefined ? '' : 'goes'}>
      <p className="label">
        {/* Without words to stand at, the mark stands at the name. */}
        {text === undefined && mark !== undefined && <IconOf name={mark} />}
        {link === undefined ? label : <a className="open" {...linkProps(link)}>{label}</a>}
      </p>
      <p className="value">{value}</p>
      {text !== undefined && (
        <p className={`under-it ${color === undefined ? '' : `toned ${color}`}`}>
          {mark !== undefined && <IconOf name={mark} />}
          {text}
        </p>
      )}
      {trend !== undefined && trend.length > 1 && <Trend values={trend} color={color} />}
    </li>
  );
}

const n = (value: number): string => value.toFixed(2);

/** How it went lately, as a shape alone: what it says exactly is for a chart. */
function Trend({ values, color }: { values: number[]; color: Stat['color'] }) {
  const low = Math.min(...values);
  const high = Math.max(...values);
  // What does not change is a line in the middle, and not one on the ground.
  const y = (value: number) => (high === low ? 15 : 27 - ((value - low) / (high - low)) * 24);
  const line = values.map((value, at) => `${n((at / (values.length - 1)) * 100)} ${n(y(value))}`).join('L');
  const ink = `var(--ink-${color ?? 'blue'})`;
  const write = (value: number) => value.toLocaleString('en', { maximumFractionDigits: 2 });
  return (
    <>
      <svg className="trend" viewBox="0 0 100 30" preserveAspectRatio="none" aria-hidden="true">
        <path d={`M${line}L100 30L0 30Z`} fill={ink} fillOpacity="0.1" />
        <path d={`M${line}`} fill="none" stroke={ink} strokeWidth="1.75" strokeLinejoin="round" strokeLinecap="round" vectorEffect="non-scaling-stroke" />
      </svg>
      <span className="sr-only">
        Lately from {write(values[0] ?? 0)} to {write(values.at(-1) ?? 0)}, between {write(low)} and {write(high)}.
      </span>
    </>
  );
}
