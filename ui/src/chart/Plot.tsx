import { memo, useLayoutEffect, useMemo, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import type { Chart } from '../protocol';
import type { Ink } from './colors';
import { barsOf, frameOf, linesOf, type Frame } from './draw';
import { lengthOf } from '../parts/measure';
import { isSign, labelsUnder, reaches, said, scaleOf, totalOf, withUnit, writeTicks, type Reach } from './scale';

/** How long words are in a chart's letters. */
const letters = (text: string): number => lengthOf(text);

/** How tall a chart is unless PHP says so. */
export const HEIGHT = 260;

interface Props {
  chart: Chart;
  inks: Ink[];
  /** The series that are shown, by their places. */
  shown: number[];
  /** The one that is pointed at in the legend. */
  lit: number | null;
  height: number;
}

/**
 * A chart's surface. What is pointed at, or gone to with the arrow keys, is
 * written out beside it, all series at once: nobody has to hit a line.
 */
export function Plot({ chart, inks, shown, lit, height }: Props) {
  const [box, width] = useWidth();
  const [at, setAt] = useState<number | null>(null);
  /** Only what is gone to by key is read out: a pointer passes over far too much. */
  const [isRead, setRead] = useState(false);
  const { labels, is, unit } = chart;
  const count = labels.length;
  const isStacked = chart.stacked === true;

  const drawn = useMemo(() => {
    const series = shown.flatMap((which) => chart.series[which] ?? []);
    // A line over the bars is on its own, and is not stacked on them.
    const bars = reaches(series.filter((one) => one.line !== true), count, isStacked);
    const over = reaches(series.filter((one) => one.line === true), count, false);
    const reached = series.map((one) => (one.line === true ? over : bars).shift() ?? []);
    const ends = reached.flatMap((row) => row.flatMap((reach) => (reach === null ? [] : [reach.to])));
    const whole = chart.series.every(({ values }) => values.every((value) => value === null || Number.isInteger(value)));
    const top = unit !== undefined && !isSign(unit) ? 24 : 8;
    const right = 6;
    // The numbers decide how much room is left for the labels, and these how much for the numbers: twice is enough.
    let under = labelsUnder(labels, (width - 40) / count, letters);
    let scale = scaleOf(ends, { min: chart.min, max: chart.max, most: 5, whole });
    let left = 40;
    for (let turn = 0; turn < 2; turn++) {
      scale = scaleOf(ends, { min: chart.min, max: chart.max, most: Math.max(2, Math.round((height - top - under.height) / 46)), whole });
      const written = writeTicks(scale.ticks).map((text) => (unit !== undefined && isSign(unit) ? withUnit(text, unit) : text));
      left = Math.ceil(Math.max(...written.map((text) => lengthOf(text)))) + 10;
      if (under.slanted) left = Math.max(left, under.height - 12 - (width - left) / count / 2);
      under = labelsUnder(labels, (width - left - right) / count, letters);
    }
    const written = writeTicks(scale.ticks).map((text) => (unit !== undefined && isSign(unit) ? withUnit(text, unit) : text));
    const frame = frameOf(is, count, scale, { left, top, width: Math.max(10, width - left - right), height: Math.max(40, height - top - under.height - 8) });
    return { reached, scale, written, under, frame };
  }, [chart, shown, width, height, count, isStacked, is, unit, labels]);
  const { reached, scale, written, under, frame } = drawn;

  // The first and the last are moved in to be seen whole. What they come too near to by it is left out.
  const places = useMemo(() => {
    let next = Infinity;
    return under.labels
      .toReversed()
      .map(({ at: place, lines }) => {
        const half = under.slanted ? 0 : Math.max(...lines.map(letters)) / 2;
        return { at: place, lines, half, x: Math.max(half, Math.min(width - half, frame.x(place))) };
      })
      .filter(({ x, half }) => {
        const fits = under.slanted || x + half + 6 <= next;
        if (fits) next = x - half;
        return fits;
      });
  }, [under, frame, width]);

  // Another answer may have fewer places than the one that was looked at.
  const now = at === null || at >= count ? null : at;
  const point = (event: PointerEvent<HTMLElement>) => {
    const x = event.clientX - event.currentTarget.getBoundingClientRect().left;
    setRead(false);
    setAt(Math.max(0, Math.min(count - 1, Math.round((x - frame.x(0)) / frame.slot))));
  };
  const keys = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
      if (now !== null) event.stopPropagation();
      setAt(null);
      return;
    }
    const far = Math.max(2, Math.round(count / 10));
    const from = now ?? (event.key === 'ArrowLeft' ? count : -1);
    const to = { ArrowRight: from + 1, ArrowLeft: from - 1, PageDown: from + far, PageUp: from - far, Home: 0, End: count - 1 }[event.key];
    if (to === undefined || event.ctrlKey || event.metaKey || event.altKey) return;
    event.preventDefault();
    setRead(true);
    setAt(Math.max(0, Math.min(count - 1, to)));
  };
  const lines = useMemo(() => new Set(chart.series.flatMap((one, which) => (one.line === true ? [which] : []))), [chart]);
  const nothing = Math.max(scale.low, Math.min(scale.high, 0));
  const rows = shown.map((which) => ({ which, name: chart.series[which]?.name ?? '', text: now === null ? '' : said(chart.series[which], now) }));
  const total = now === null || !isStacked || rows.length < 2 ? null : totalOf(shown.flatMap((which) => (chart.series[which]?.line === true ? [] : (chart.series[which] ?? []))), now);
  return (
    <div
      ref={box}
      className="plot"
      style={{ height }}
      tabIndex={0}
      role="group"
      aria-roledescription="chart"
      aria-label={`${chart.title}: ${count === 1 ? labels[0] : `${labels[0]} to ${labels[count - 1]}`}. The arrow keys read out its values.`}
      onKeyDown={keys}
      onPointerDown={point}
      onPointerMove={point}
      onPointerLeave={(event) => event.pointerType === 'mouse' && setAt(null)}
      onBlur={() => setAt(null)}
    >
      <svg width={width} height={height} viewBox={`0 0 ${width} ${height}`} aria-hidden="true">
        {scale.ticks.map((tick, index) => (
          <g key={tick}>
            <line className={tick === nothing ? 'base' : 'line'} x1={frame.left} x2={frame.left + frame.width} y1={Math.round(frame.y(tick)) + 0.5} y2={Math.round(frame.y(tick)) + 0.5} />
            <text x={frame.left - 8} y={frame.y(tick)} dy="0.35em" textAnchor="end">
              {written[index]}
            </text>
          </g>
        ))}
        {unit !== undefined && !isSign(unit) && (
          <text x={0} y={11}>
            {unit}
          </text>
        )}
        {now !== null && is === 'bar' && <rect className="lit" x={frame.x(now) - frame.slot / 2} y={frame.top} width={Math.max(1, frame.slot)} height={frame.height} />}
        {now !== null && is === 'line' && <line className="hair" x1={frame.x(now)} x2={frame.x(now)} y1={frame.top} y2={frame.top + frame.height} />}
        <Marks is={is} lines={lines} isStacked={isStacked} reached={reached} shown={shown} inks={inks} frame={frame} nothing={nothing} lit={lit} />
        {now !== null &&
          shown.map((which, index) => {
            if (is !== 'line' && !lines.has(which)) return null;
            const reach = reached[index]?.[now];
            return reach === null || reach === undefined ? null : <circle key={which} className="dot" cx={frame.x(now)} cy={frame.y(reach.to)} r={4.5} fill={inks[which]?.color} />;
          })}
        {places.map(({ at: place, lines, x }) => {
          const y = frame.top + frame.height + 18;
          if (under.slanted) {
            return (
              <text key={place} textAnchor="end" transform={`translate(${frame.x(place) + 5} ${y - 4}) rotate(-45)`}>
                {lines[0]}
              </text>
            );
          }
          return (
            <text key={place} textAnchor="middle" y={y}>
              {lines.map((line, index) => (
                <tspan key={index} x={x} dy={index === 0 ? 0 : 15}>
                  {line}
                </tspan>
              ))}
            </text>
          );
        })}
      </svg>
      {now !== null && <Told label={labels[now] ?? ''} x={frame.x(now)} aside={is === 'bar' ? frame.slot / 2 : 0} width={width} rows={rows} inks={inks} is={is} lines={lines} total={total} />}
      <span className="sr-only" role="status">
        {now !== null && isRead ? `${labels[now]}: ${rows.map(({ name, text }) => (rows.length === 1 ? text : `${name} ${text}`)).join(', ')}${total === null ? '' : `, in all ${total}`}` : ''}
      </span>
    </div>
  );
}

interface MarksProps {
  is: Chart['is'];
  /** The series that are lines over the bars. */
  lines: ReadonlySet<number>;
  isStacked: boolean;
  reached: (Reach | null)[][];
  shown: number[];
  inks: Ink[];
  frame: Frame;
  nothing: number;
  lit: number | null;
}

/** The lines and bars. They stay as they are while the pointer moves over them. */
const Marks = memo(function Marks({ is, lines: over, isStacked, reached, shown, inks, frame, nothing, lit }: MarksProps) {
  const bars = shown.filter((which) => !over.has(which));
  // What compares lies over what is compared.
  const all = reached.map((row, index) => ({ row, which: shown[index] ?? 0 })).sort((one, other) => Number(over.has(one.which)) - Number(over.has(other.which)));
  return all.map(({ row, which }) => {
    const ink = inks[which];
    const faint = lit !== null && lit !== which ? 'faint' : '';
    if (over.has(which)) {
      const { line, alone } = linesOf(row, frame);
      return (
        <g key={which} className={faint}>
          <path className="run under" d={line} />
          <path className="run" stroke={ink?.color} d={line} />
          {alone.map((at) => (
            <circle key={at} className="dot" cx={frame.x(at)} cy={frame.y(row[at]?.to ?? 0)} r={3.5} fill={ink?.color} />
          ))}
        </g>
      );
    }
    if (is === 'bar') return <path key={which} className={faint} fill={ink?.color} fillOpacity={ink?.broken === true ? 0.5 : 1} d={barsOf(row, bars.indexOf(which), bars.length, isStacked, frame)} />;
    // From below nothing the wash under a line would hang in the air.
    const based = isStacked ? row : row.map((reach) => (reach === null ? null : { ...reach, from: nothing }));
    const { line, area, alone } = linesOf(based, frame);
    const dots = frame.slot >= 36 && row.length > 1 ? row.flatMap((reach, at) => (reach === null ? [] : [at])) : alone;
    return (
      <g key={which} className={faint}>
        {(isStacked || (shown.length === 1 && nothing === 0)) && <path className="wash" fill={ink?.color} fillOpacity={isStacked ? 0.28 : 0.1} d={area} />}
        <path className="run" stroke={ink?.color} strokeDasharray={ink?.broken === true ? '5 4' : undefined} d={line} />
        {dots.map((at) => (
          <circle key={at} className="dot" cx={frame.x(at)} cy={frame.y(row[at]?.to ?? 0)} r={row.length === 1 ? 5 : 3.5} fill={ink?.color} />
        ))}
      </g>
    );
  });
});

interface ToldProps {
  label: string;
  x: number;
  aside: number;
  width: number;
  rows: { which: number; name: string; text: string }[];
  inks: Ink[];
  is: Chart['is'];
  lines: ReadonlySet<number>;
  total: string | null;
}

/** The values at one place, beside it on the side that has more room. */
function Told({ label, x, aside, width, rows, inks, is, lines, total }: ToldProps) {
  const box = useRef<HTMLDivElement>(null);
  useLayoutEffect(() => {
    if (box.current === null) return;
    const own = box.current.offsetWidth;
    const away = Math.min(aside, 40) + 12;
    const beside = x + away + own <= width ? x + away : x - away - own;
    box.current.style.left = `${Math.max(0, Math.min(width - own, beside))}px`;
  });
  return (
    <div ref={box} className="values" aria-hidden="true">
      <p>{label}</p>
      <table>
        <tbody>
          {rows.map(({ which, name, text }) => (
            <tr key={which}>
              <td>
                <Key ink={inks[which]} is={lines.has(which) ? 'line' : is} />
                {name}
              </td>
              <td>{text}</td>
            </tr>
          ))}
          {total !== null && (
            <tr className="sum">
              <td>In all</td>
              <td>{total}</td>
            </tr>
          )}
        </tbody>
      </table>
    </div>
  );
}

/** The colour of a series beside its name, in the shape it has in the chart. */
export function Key({ ink, is }: { ink: Ink | undefined; is: Chart['is'] }) {
  return (
    <svg className="key" width="14" height="10" aria-hidden="true">
      {is === 'line' ? (
        <line x1="1" x2="13" y1="5" y2="5" stroke={ink?.color} strokeWidth="2.5" strokeLinecap="round" strokeDasharray={ink?.broken === true ? '4 4' : undefined} />
      ) : (
        <rect x="2" width="10" height="10" rx="2.5" fill={ink?.color} fillOpacity={ink?.broken === true ? 0.5 : 1} />
      )}
    </svg>
  );
}

const FALLBACK = 640;

function useWidth() {
  const box = useRef<HTMLDivElement>(null);
  const [width, setWidth] = useState(FALLBACK);
  useLayoutEffect(() => {
    const measure = () => setWidth(box.current?.clientWidth || FALLBACK);
    measure();
    const watch = new ResizeObserver(measure);
    if (box.current !== null) watch.observe(box.current);
    return () => watch.disconnect();
  }, []);
  return [box, width] as const;
}
