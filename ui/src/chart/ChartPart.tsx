import { use, useId, useMemo, useState } from 'react';
import { amend, kept, useKept } from '../address';
import { Filters } from '../list/Filters';
import { changed, filterName } from '../list/query';
import { MarkOf } from '../Marks';
import { Coming, Filled, useFilled } from '../part/Filled';
import { Part } from '../part/Part';
import { WhereContext } from '../part/where';
import { Trouble } from '../parts/Trouble';
import type { Chart, ChartBlock } from '../protocol';
import { inksOf, type Ink } from './colors';
import { HEIGHT, Key, Plot } from './Plot';
import { said } from './scale';

export function ChartPart({ block }: { block: ChartBlock }) {
  const height = block.height ?? HEIGHT;
  return (
    <Part block={block} guess={height + 88} bones={<Coming title={block.title} />}>
      <Asked block={block} height={height} />
    </Part>
  );
}

function Asked({ block, height }: { block: ChartBlock; height: number }) {
  // A filter of the chart's own is not in the address, which is the page's, but is found again after going back.
  const query = useKept()?.lists?.[block.id]?.query ?? '';
  const { place } = use(WhereContext);
  const asked = useFilled<Chart>(block, query);
  const { answer: chart, error } = asked;
  const [isTable, setTable] = useState(false);
  /** By their names, as another answer may have others in their places. */
  const [hidden, hide] = useState<ReadonlySet<string>>(new Set());
  const [lit, light] = useState<number | null>(null);
  const plot = useId();
  const inks = useMemo(() => inksOf(chart?.series ?? []), [chart]);
  const shown = useMemo(() => {
    const all = chart?.series.map((_, which) => which) ?? [];
    const some = all.filter((which) => !hidden.has(chart?.series[which]?.name ?? ''));
    // Those that were hidden may be all there are in another answer.
    return some.length === 0 ? all : some;
  }, [chart, hidden]);
  if (chart === null && error === null) return <Coming title={block.title} />;
  const isEmpty = chart === null || chart.labels.length === 0 || chart.series.every(({ values }) => values.every((value) => value === null));
  const toggle = (which: number) => {
    const all = chart?.series ?? [];
    const next = new Set(all.filter((_, index) => !shown.includes(index)).map(({ name }) => name));
    const name = all[which]?.name ?? '';
    if (next.has(name)) next.delete(name);
    else next.add(name);
    // A chart of nothing helps nobody: hiding the last one brings back all.
    hide(next.size >= all.length ? new Set() : next);
  };
  const tools = chart !== null && (
    <div className="tools-end">
      {chart.filters !== undefined && (
        <Filters
          filters={chart.filters}
          whose={{ ...place, part: block.id }}
          set={(filter, value) => amend({ lists: { ...kept().lists, [block.id]: { query: changed(query, { [filterName(filter)]: value ?? '' }) } } })}
        />
      )}
      {!isEmpty && (
        <button type="button" className="plain" aria-pressed={isTable} aria-label={`${chart.title} as a table`} data-tip={isTable ? 'Show as a chart' : 'Show as a table'} onClick={() => setTable(!isTable)}>
          <MarkOf mark={isTable ? 'chart' : 'table'} />
        </button>
      )}
    </div>
  );
  return (
    <Filled block={block} asked={asked} tools={tools} className="chart">
      {chart === null || isEmpty ? (
        <div className="blank" style={{ minHeight: height }}>
          <Trouble mark="empty" title={chart?.empty ?? 'Nothing to show yet'} />
        </div>
      ) : (
        <>
          {chart.series.length > 1 && <Legend chart={chart} inks={inks} shown={shown} toggle={toggle} light={light} controls={plot} />}
          <div id={plot}>{isTable ? <Numbers chart={chart} shown={shown} height={height} /> : <Plot chart={chart} inks={inks} shown={shown} lit={lit} height={height} />}</div>
        </>
      )}
    </Filled>
  );
}

/** What each colour is. Pressing one hides it, and pointing at it brings it out among the others. */
function Legend({ chart, inks, shown, toggle, light, controls }: { chart: Chart; inks: Ink[]; shown: number[]; toggle: (which: number) => void; light: (which: number | null) => void; controls: string }) {
  return (
    <ul className="legend" aria-label="What is shown">
      {chart.series.map(({ name }, which) => {
        const isShown = shown.includes(which);
        return (
          <li key={which}>
            <button
              type="button"
              aria-pressed={isShown}
              aria-controls={controls}
              onClick={() => {
                toggle(which);
                light(null);
              }}
              onPointerEnter={(event) => event.pointerType === 'mouse' && isShown && light(which)}
              onPointerLeave={() => light(null)}
            >
              <Key ink={inks[which]} is={chart.is} />
              {name}
            </button>
          </li>
        );
      })}
    </ul>
  );
}

/** The same numbers in words, for whoever does not see the chart or wants them exactly. */
function Numbers({ chart, shown, height }: { chart: Chart; shown: number[]; height: number }) {
  return (
    <div className="rows numbers" style={{ height }} tabIndex={0} role="region" aria-label={`${chart.title}, the numbers`}>
      <table aria-label={chart.title}>
        <thead>
          <tr>
            <th scope="col">
              <span className="sr-only">Of</span>
            </th>
            {shown.map((which) => (
              <th key={which} scope="col" className="end">
                <span>{chart.series[which]?.name}</span>
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {chart.labels.map((label, at) => (
            <tr key={at}>
              <th scope="row">{label}</th>
              {shown.map((which) => (
                <td key={which} className="end short">
                  {said(chart.series[which], at)}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
