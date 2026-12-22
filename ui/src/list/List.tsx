import { useEffect, useId, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import type { Step } from '../address';
import { useAnswer } from '../answer';
import { MarkOf } from '../Marks';
import { Trouble } from '../parts/Trouble';
import type { Filter, List as Answer } from '../protocol';
import { NotShown, Title } from '../Screen';
import { Bones } from './Bones';
import { ColumnsMenu, useShown } from './ColumnsMenu';
import { Filters, SortBy } from './Filters';
import { changed, filterName, get } from './query';
import { Rows } from './Rows';
import { Search } from './Search';

export type SetList = (query: string, options?: { trail?: Step[]; replace?: boolean }) => void;

interface Props {
  id: string;
  /** What it is called before it has answered. */
  label: string | undefined;
  /** The panel's name, when the list is a screen of its own and not a part of one. */
  panel?: string;
  /** The address that is asked, up to where the query goes. */
  source: string;
  query: string;
  trail: Step[];
  set: SetList;
}

/** Below this a table's columns do not fit, and each row is a card. */
const NARROW = 600;

const count = (number: number): string => number.toLocaleString('en');

export function List({ id, label, panel, source, query, trail, set }: Props) {
  const { answer: list, old, busy, error, again } = useAnswer<Answer>(source + query);
  const [isNarrow, box] = useNarrow();
  const [shown, showColumn] = useShown(source, list?.columns ?? []);
  const title = useId();
  const usual = useRef(new Map<string, string | null>());
  const paged = useRef(false);

  useEffect(() => {
    if (list === null || old) return;
    // Without a word in the address a filter is at its default, so this is where one is seen.
    for (const filter of list.filters) {
      if (get(query, filterName(filter)) === null) usual.current.set(filter.name, filter.value);
    }
    if (!paged.current) return;
    paged.current = false;
    // The next rows are read from their beginning.
    if ((box.current?.getBoundingClientRect().top ?? 0) < 0) box.current?.scrollIntoView();
  }, [list, old, query, box]);

  const isScreen = panel !== undefined;
  const name = list?.title ?? label;
  const around = (inside: ReactNode, columnsMenu: ReactNode = null) => (
    <>
      {isScreen && (name === undefined ? <span className="bone" /> : <Title text={name} panel={panel} />)}
      <section ref={box} className="card list" aria-labelledby={isScreen ? undefined : title} aria-label={isScreen ? name : undefined} aria-busy={busy}>
        {!isScreen && (
          <div className="head">
            <h2 id={title}>{name}</h2>
            {columnsMenu}
          </div>
        )}
        {inside}
      </section>
    </>
  );

  if (error !== null && isScreen && (list === null || error.status === 404)) {
    // A part of the address that the list does not know: without it there is a list.
    if (query !== '' && error.status !== 404 && error.status !== 0 && error.status < 500) {
      return around(
        <Trouble title="This address asks for something that is not here" message={error.message}>
          <button type="button" className="button" onClick={() => set('')}>
            Show the whole list
          </button>
        </Trouble>,
      );
    }
    return <NotShown panel={panel} error={error} again={again} />;
  }
  if (list === null) {
    return around(error === null ? <Bones rows={isScreen ? 10 : 3} tools={isScreen} /> : <Trouble title="This could not be loaded" message={error.message} again={again} />);
  }

  const q = get(query, 'q') ?? '';
  const after = get(query, 'after');
  const isSet = q !== '' || list.filters.some((filter) => filter.value !== null);
  /** An empty value takes a default off; where there is none the filter only leaves the address. */
  const offValue = (filter: Filter): string | null => (usual.current.get(filter.name) === null ? null : '');
  const without = () => Object.fromEntries(list.filters.map((filter) => [filterName(filter), offValue(filter)]));
  const sort = get(query, 'sort') ?? list.sort;
  const before = trail.reduce((sum, step) => sum + step.rows, 0);
  // A list that was sent to someone from its middle does not say how many rows came before.
  const isPlaced = after === null || trail.length > 0;
  const pages = list.next !== null || after !== null;
  // A handful of rows in a part is seen at once, and looking through them needs no tools.
  const hasTools = isScreen || isSet || pages || list.rows.length > 5;
  const columns = list.columns.filter((column) => shown(column));
  const toggleable = list.columns.filter((column) => column.toggleable === true);
  const turn = (next: string, steps: Step[]) => {
    paged.current = true;
    set(next, { trail: steps });
  };
  const range =
    list.rows.length === 0
      ? ''
      : isPlaced && (pages || (list.total ?? list.rows.length) > list.rows.length)
        ? `${count(before + 1)}–${count(before + list.rows.length)}${list.total === undefined ? '' : ` of ${count(list.total)}`}`
        : `${count(list.rows.length)} ${list.rows.length === 1 ? 'row' : 'rows'}${list.total === undefined || list.total === list.rows.length ? '' : ` of ${count(list.total)}`}`;

  const canSort = isNarrow && hasTools && list.rows.length > 1 && columns.some((column) => column.sortable === true);
  // There is nothing to choose columns for in a list that has no rows at all.
  const menu = toggleable.length > 0 && (list.rows.length > 0 || isSet) ? <ColumnsMenu columns={toggleable} shown={shown} show={showColumn} /> : null;
  const tools = (
    <>
      {hasTools && list.search !== undefined && (
        <Search
          value={q}
          placeholder={list.search}
          name={name ?? ''}
          hint={isScreen}
          change={(text, isMore) => set(changed(query, { q: text === '' ? null : text }), { replace: isMore })}
        />
      )}
      {hasTools && <Filters filters={list.filters} set={(filter, value) => set(changed(query, { [filterName(filter)]: value ?? offValue(filter) }))} />}
      {isSet && (list.filters.filter((filter) => filter.value !== null).length > 1 || (q !== '' && list.filters.some((filter) => filter.value !== null))) && (
        <button type="button" className="link" onClick={() => set(changed(query, { q: null, ...without() }))}>
          Clear all
        </button>
      )}
      {(canSort || (isScreen && menu !== null)) && (
        <div className="end">
          {canSort && <SortBy columns={columns} sort={sort} set={(next) => set(changed(query, { sort: next }))} />}
          {isScreen && menu}
        </div>
      )}
    </>
  );
  const hasBar = (hasTools && (list.search !== undefined || list.filters.length > 0)) || canSort || (isScreen && menu !== null);

  return around(
    <>
      {busy && <div className="busy" />}
      <p className="sr-only" role="status">
        {old || busy ? '' : list.rows.length === 0 ? 'No rows' : `${range} shown`}
      </p>
      {hasBar && <div className="tools">{tools}</div>}
      {error !== null ? (
        <div className="rows">
          <Trouble title="This could not be loaded" message={error.message} again={again} />
        </div>
      ) : list.rows.length === 0 ? (
        <div className="rows">
          {isSet || after !== null ? (
            <Trouble mark="search" title="Nothing matches" message={isSet ? 'Try other words, or take a filter off.' : 'There are no more rows.'}>
              <button type="button" className="button" onClick={() => set(changed(query, { q: null, ...without() }))}>
                {isSet ? 'Clear search and filters' : 'First page'}
              </button>
            </Trouble>
          ) : (
            <Trouble mark="empty" title={list.empty ?? 'Nothing here yet'} />
          )}
        </div>
      ) : (
        <Rows
          id={id}
          name={name ?? ''}
          list={list}
          columns={columns}
          isNarrow={isNarrow}
          sort={sort}
          setSort={(next) => set(changed(query, { sort: next }))}
        />
      )}
      {error === null && list.rows.length > 0 && (isScreen || pages || list.total !== undefined) && (
        <div className="foot">
          <span>{range}</span>
          {pages && (
            <div>
              {!isPlaced ? (
                <button type="button" className="button" onClick={() => turn(changed(query, {}), [])}>
                  First page
                </button>
              ) : (
                <Page
                  off={trail.length === 0}
                  go={() => {
                    const step = trail.at(-1);
                    if (step !== undefined) turn(changed(query, { after: step.after === '' ? null : step.after }), trail.slice(0, -1));
                  }}
                >
                  <MarkOf mark="back" />
                  Previous
                </Page>
              )}
              <Page
                off={list.next === null || old}
                go={() => turn(changed(query, { after: list.next }), isPlaced ? [...trail, { after: after ?? '', rows: list.rows.length }] : [])}
              >
                Next
                <MarkOf mark="forward" />
              </Page>
            </div>
          )}
        </div>
      )}
    </>,
    menu,
  );
}

/** A button that leads nowhere for now stays where it is, so that whoever stands on it does too. */
function Page({ off, go, children }: { off: boolean; go: () => void; children: ReactNode }) {
  return (
    <button type="button" className="button" aria-disabled={off} onClick={() => off || go()}>
      {children}
    </button>
  );
}

/** Whether a list has little room, known before it is first drawn. */
function useNarrow() {
  const box = useRef<HTMLElement>(null);
  const [isNarrow, setNarrow] = useState(() => innerWidth < NARROW);
  useLayoutEffect(() => {
    if (box.current === null) return;
    const measure = () => setNarrow((box.current?.clientWidth || NARROW) < NARROW);
    measure();
    const watch = new ResizeObserver(measure);
    watch.observe(box.current);
    return () => watch.disconnect();
  }, []);
  return [isNarrow, box] as const;
}
