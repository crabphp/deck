import { useEffect, useId, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { Acting } from '../act/Acting';
import { Acts, openOf } from '../act/Acts';
import type { Asking, Place, Target } from '../act/doing';
import type { Step } from '../address';
import { useAnswer } from '../answer';
import { Icons, MarkOf } from '../Marks';
import { Trouble } from '../parts/Trouble';
import { Stale } from '../part/Stale';
import { useFresh } from '../part/Part';
import { useNarrow as useSmall } from '../parts/narrow';
import type { Done, Filter, List as Answer } from '../protocol';
import { Named } from '../part/Named';
import { NotShown, Title } from '../Screen';
import { Bones } from './Bones';
import { useChosen, type ChosenRows } from './chosen';
import { ColumnsMenu, useShown } from './ColumnsMenu';
import { Filters, SortBy } from './Filters';
import { fits } from './fits';
import { changed, filterName, get } from './query';
import { nameOf, Rows } from './Rows';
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
  /** Whose actions are done here. */
  place: Place;
  query: string;
  trail: Step[];
  set: SetList;
  /** The seconds after which it is asked for again by itself. */
  every?: number | undefined;
}

/** Below this most tables do not fit, and each row is a card unless its columns are few and short. */
const NARROW = 600;

/** Brings all of a filter into its line, and not only what of it has the focus: browsers leave one alone that is seen in part. */
const follow = (at: Element | null) => at?.closest('.filter, .link')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });

const count = (number: number): string => number.toLocaleString('en');

export function List({ id, label, panel, source, place, query, trail, set, every }: Props) {
  const asked = useAnswer<Answer>(source + query);
  const { answer: list, old, busy, error, again, stale } = asked;
  useFresh(asked, every);
  const [width, box] = useWidth();
  const [shown, showColumn] = useShown(source, list?.columns ?? []);
  const title = useId();
  const usual = useRef(new Map<string, string | null>());
  const paged = useRef(false);
  const chosen = useChosen();
  const isSmall = useSmall();
  /** After something was done, the row with the button one stood on may be gone. */
  const acted = useRef<string[] | null>(null);
  const strip = useRef<HTMLDivElement>(null);
  const narrowedBy = list?.filters.map(({ value }) => value).join('\n');
  useEffect(() => {
    if (strip.current === null) return;
    // On a phone a filter that was set goes to the front of its line, and is followed there.
    strip.current.scrollLeft = 0;
    if (strip.current.contains(document.activeElement)) follow(document.activeElement);
  }, [narrowedBy]);

  const isEmptyPage = list !== null && !old && !busy && list.rows.length === 0 && trail.length > 0;
  useEffect(() => {
    // The last rows of the last page were deleted: what comes before them is what there is.
    const step = trail.at(-1);
    if (isEmptyPage && step !== undefined) set(changed(query, { after: step.after === '' ? null : step.after }), { trail: trail.slice(0, -1), replace: true });
  }, [isEmptyPage]);
  useEffect(() => {
    if (acted.current === null || busy || list === null) return;
    const gone = acted.current.filter((key) => chosen.has(key) && !list.rows.some((row) => row.key === key));
    if (gone.length > 0) chosen.drop(gone);
    acted.current = null;
    if (document.activeElement === document.body || document.activeElement === null) box.current?.focus({ preventScroll: true });
  }, [list, busy, box]);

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
  const header = list?.header ?? [];
  const heads = header.length > 0 && <Acts acts={header} at="header" targets={[]} main={isScreen} most={isSmall ? 2 : isScreen ? 4 : 3} />;
  const done = ({ at, targets }: Asking, answer: Done) => {
    acted.current = targets.map(({ key }) => key);
    // Those it failed for stay chosen, to try again or to look at.
    if (at === 'bulk') chosen.drop(targets.map(({ key }) => key).filter((key) => answer.failed?.some((row) => row.key === key) !== true));
  };
  const around = (inside: ReactNode, columnsMenu: ReactNode = null) => (
    <Icons icons={list?.icons}>
      <Acting place={place} done={done}>
        {isScreen &&
          (name === undefined ? (
            <span className="bone" />
          ) : (
            <Title text={name} says={list?.text} panel={panel}>
              {heads}
            </Title>
          ))}
        <section ref={box} tabIndex={-1} className={`card list ${width < NARROW ? 'tight' : ''}`} aria-labelledby={isScreen || name === undefined ? undefined : title} aria-label={isScreen ? name : undefined} aria-busy={busy}>
          {!isScreen && (
            <div className="head">
              <Named id={title} title={name} text={list?.text} />
              <Stale message={stale} again={() => again()} />
              {heads}
              {columnsMenu}
            </div>
          )}
          {inside}
        </section>
      </Acting>
    </Icons>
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
    return <NotShown panel={panel} error={error} again={() => again()} />;
  }
  if (list === null) {
    return around(error === null ? <Bones rows={isScreen ? 10 : 3} tools={isScreen} /> : <Trouble title="This could not be loaded" message={error.message} again={() => again()} />);
  }

  const q = get(query, 'q') ?? '';
  const after = get(query, 'after');
  const isOn = (filter: Filter) => filter.value !== null && filter.kept !== true;
  const isSet = q !== '' || list.filters.some(isOn);
  /** An empty value takes a default off; where there is none the filter only leaves the address. */
  const offValue = (filter: Filter): string | null => (usual.current.get(filter.name) === null ? null : '');
  const without = () => Object.fromEntries(list.filters.filter((filter) => filter.kept !== true).map((filter) => [filterName(filter), offValue(filter)]));
  const sort = get(query, 'sort') ?? list.sort;
  const before = trail.reduce((sum, step) => sum + step.rows, 0);
  // A list that was sent to someone from its middle does not say how many rows came before.
  const isPlaced = after === null || trail.length > 0;
  const pages = list.next !== null || after !== null;
  // A handful of rows in a part is seen at once, and looking through them needs no tools.
  const hasTools = isScreen || isSet || pages || list.rows.length > 5;
  const columns = list.columns.filter((column) => shown(column));
  const isNarrow = width < NARROW && !fits(list, columns, width, Math.min(list.actions.length, 4));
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
      {hasTools && list.filters.length > 0 && (
        <div className="strip" ref={strip} onFocus={(event) => follow(event.target)}>
          <Filters filters={list.filters} whose={place} set={(filter, value) => set(changed(query, { [filterName(filter)]: value ?? offValue(filter) }))} />
          {isSet && (list.filters.filter(isOn).length > 1 || (q !== '' && list.filters.some(isOn))) && (
            <button type="button" className="link" onClick={() => set(changed(query, { q: null, ...without() }))}>
              Clear all
            </button>
          )}
        </div>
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
          <Trouble title="This could not be loaded" message={error.message} again={() => again()} />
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
          chosen={list.bulk.length > 0 ? chosen : null}
          open={openOf(list.actions, isNarrow)}
        />
      )}
      {list.bulk.length > 0 && <Bar acts={list.bulk} chosen={chosen} page={list.rows.map((row): Target => ({ key: row.key, name: nameOf(list, row) }))} most={isNarrow ? 2 : 4} />}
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

/** What can be done with the rows that are chosen. It stays at the bottom of the window while one looks through them. */
function Bar({ acts, chosen, page, most }: { acts: Answer['bulk']; chosen: ChosenRows; page: Target[]; most: number }) {
  const { targets } = chosen;
  const elsewhere = targets.filter(({ key }) => !page.some((row) => row.key === key)).length;
  const says = targets.length === 0 ? '' : `${count(targets.length)} chosen${elsewhere === 0 ? '' : `, ${count(elsewhere)} not on this page`}`;
  return (
    <>
      <span className="sr-only" role="status">
        {says}
      </span>
      {targets.length > 0 && (
        <div className="chosen" role="group" aria-label="The chosen rows">
          <button type="button" className="plain" aria-label="Choose none" data-tip="Choose none" onClick={chosen.clear}>
            <MarkOf mark="close" />
          </button>
          <span>{says}</span>
          <Acts acts={acts} at="bulk" targets={targets} most={most} />
        </div>
      )}
    </>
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

/** How wide a list is, guessed before it is first drawn. */
function useWidth() {
  const box = useRef<HTMLElement>(null);
  const [width, setWidth] = useState(() => innerWidth);
  useLayoutEffect(() => {
    if (box.current === null) return;
    const measure = () => setWidth(box.current?.clientWidth || NARROW);
    measure();
    const watch = new ResizeObserver(measure);
    watch.observe(box.current);
    return () => watch.disconnect();
  }, []);
  return [width, box] as const;
}
