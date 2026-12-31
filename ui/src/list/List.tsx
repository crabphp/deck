import { useCallback, useEffect, useId, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { Acting } from '../act/Acting';
import { Acts, openOf } from '../act/Acts';
import type { Asking, Place, Target } from '../act/doing';
import { go, isHeld, leaving, type Step } from '../address';
import { useAnswer } from '../answer';
import { Icons, MarkOf } from '../Marks';
import { Peek } from '../peek/Peek';
import { Trouble } from '../parts/Trouble';
import { Stale } from '../part/Stale';
import { useFresh } from '../part/Part';
import { isTaken } from '../parts/keys';
import { useNarrow as useSmall, usePhone, useWide } from '../parts/narrow';
import { useSettings } from '../parts/settings';
import type { Counts, Done, Filter, List as Answer } from '../protocol';
import { Named } from '../part/Named';
import { NotShown, Title } from '../Screen';
import { Bones } from './Bones';
import { useChosen, type ChosenRows } from './chosen';
import { Compact } from './Compact';
import { Display, useShown } from './Display';
import { take } from './export';
import { Filters, SortBy } from './Filters';
import { fits } from './fits';
import { changed, filterName, get } from './query';
import { hasActions, nameOf, Rows, type Look } from './Rows';
import { Search } from './Search';
import { FilterSheet } from './Sheet';
import { useOwnViews, Views } from './Views';
import { actsOf, fitting, leastOf, TICK, widthsOf } from './widths';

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
  /** What stands at the end of a part's head. */
  more?: ReactNode;
  /** How a row is opened beside the list, where it is a screen of its own. */
  look?: Look;
  path?: string;
  closeLook?: () => void;
}

/** Below this most tables do not fit, and each row is a card unless its columns are few and short. */
const NARROW = 600;

const count = (number: number): string => number.toLocaleString('en');

export function List({ id, label, panel, source, place, query, trail, set, every, more, look, path = '', closeLook = () => {} }: Props) {
  const asked = useAnswer<Answer>(source + query);
  const { answer: list, old, busy, error, again, stale } = asked;
  useFresh(asked, every);
  const [width, box, put] = useWidth();
  const shown = useShown(source, list?.columns ?? []);
  const title = useId();
  const usual = useRef(new Map<string, string | null>());
  /** The order the list is in when nobody asks for one. */
  const order = useRef<string | null>(null);
  const paged = useRef(false);
  const chosen = useChosen();
  const isSmall = useSmall();
  const isPhone = usePhone();
  const isWide = useWide();
  const { density } = useSettings();
  const [isPicking, pick] = useState(false);
  const [isFiltering, filterBy] = useState(false);
  /** After something was done, the row with the button one stood on may be gone. */
  const acted = useRef<string[] | null>(null);
  const isScreen = panel !== undefined;
  const resource = place.resource ?? '';
  const [own, keepOwn] = useOwnViews(resource);
  const counted = isScreen && list?.total !== undefined ? `/counts/${encodeURIComponent(resource)}` : null;
  const { answer: counts } = useAnswer<Counts>(counted);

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
    if (get(query, 'sort') === null) order.current = list.sort;
    if (!paged.current) return;
    paged.current = false;
    // The next rows are read from their beginning.
    if (isScreen) box.current?.scrollTo?.(0, 0);
    else if ((box.current?.getBoundingClientRect().top ?? 0) < 0) box.current?.scrollIntoView();
  }, [list, old, query, box, isScreen]);

  // A list whose rows open their whole page has none beside it, whoever wrote the address.
  const isWhole = list?.whole === true;
  const peeked = look === undefined || isWhole ? null : look.at;
  useEffect(() => {
    if (isWhole && look?.at != null) go(`${path}/${encodeURIComponent(look.at)}`, { replace: true });
  }, [isWhole, look?.at]);

  // Whoever closes a row stands on it in the list again.
  const before = useRef(peeked);
  useEffect(() => {
    const was = before.current;
    before.current = peeked;
    if (was !== null && peeked === null) stand(id, was);
  }, [peeked, id]);

  const keyed = useRef<(event: KeyboardEvent) => void>(() => {});
  useEffect(() => {
    if (!isScreen) return;
    const keys = (event: KeyboardEvent) => keyed.current(event);
    document.addEventListener('keydown', keys);
    return () => document.removeEventListener('keydown', keys);
  }, [isScreen]);

  const name = list?.title ?? label;
  const header = list?.header ?? [];
  const heads = header.length > 0 && <Acts acts={header} at="header" targets={[]} main={isScreen} most={isSmall ? 2 : isScreen ? 4 : 3} />;
  const done = ({ at, targets }: Asking, answer: Done) => {
    acted.current = targets.map(({ key }) => key);
    // Those it failed for stay chosen, to try again or to look at.
    if (at === 'bulk') chosen.drop(targets.map(({ key }) => key).filter((key) => answer.failed?.some((row) => row.key === key) !== true));
  };
  // A screen of its own is scrolled sideways within itself, and only a phone has no room for a table at all.
  const isTight = width < NARROW && (!isScreen || isPhone);

  if (error !== null && isScreen && (list === null || error.status === 404)) {
    // A part of the address that the list does not know: without it there is a list.
    if (query !== '' && error.status !== 404 && error.status !== 0 && error.status < 500) {
      return (
        <Around place={place} done={done} icons={undefined}>
          <section ref={put} tabIndex={-1} className="screen list" aria-label={name}>
            <Title text={name ?? ''} panel={panel} isList />
            <Trouble title="This address asks for something that is not here" message={error.message}>
              <button type="button" className="button" onClick={() => set('')}>
                Show the whole list
              </button>
            </Trouble>
          </section>
        </Around>
      );
    }
    return <NotShown panel={panel} error={error} again={() => again()} />;
  }
  if (list === null) {
    const waiting = error === null ? <Bones rows={isScreen ? 12 : 3} tools={isScreen} /> : <Trouble title="This could not be loaded" message={error.message} again={() => again()} />;
    if (isScreen) {
      return (
        <section ref={put} tabIndex={-1} className="screen list" aria-label={name} aria-busy={busy}>
          {name !== undefined && <Title text={name} panel={panel} isList />}
          {waiting}
        </section>
      );
    }
    return (
      <section ref={put} tabIndex={-1} className="card list" aria-label={name} aria-busy={busy}>
        <div className="head">
          <Named id={title} title={name} text={undefined} />
        </div>
        {waiting}
      </section>
    );
  }

  const q = get(query, 'q') ?? '';
  const after = get(query, 'after');
  const isOn = (filter: Filter) => filter.value !== null && filter.kept !== true;
  const isSet = q !== '' || list.filters.some(isOn);
  /** An empty value takes a default off; where there is none the filter only leaves the address. */
  const offValue = (filter: Filter): string | null => ((filter.default ?? usual.current.get(filter.name) ?? null) === null ? null : '');
  const without = () => Object.fromEntries(list.filters.filter((filter) => filter.kept !== true).map((filter) => [filterName(filter), offValue(filter)]));
  const setFilter = (filter: Filter, value: string | null) => set(changed(query, { [filterName(filter)]: value ?? offValue(filter) }));
  const clear = () => set(changed(query, { q: null, ...without() }));
  const sort = get(query, 'sort') ?? list.sort;
  const setSort = (next: string) => set(changed(query, { sort: next }));
  const first = trail.reduce((sum, step) => sum + step.rows, 0);
  // A list that was sent to someone from its middle does not say how many rows came before.
  const isPlaced = after === null || trail.length > 0;
  const pages = list.next !== null || after !== null;
  // A handful of rows in a part is seen at once, and looking through them needs no tools.
  const hasTools = isScreen || (list.cards !== true && (isSet || pages || list.rows.length > 5));
  const page = list.rows.map((row): Target => ({ key: row.key, name: nameOf(list, row) }));
  const turn = (next: string, steps: Step[]) => {
    paged.current = true;
    set(next, { trail: steps });
  };

  const wanted = list.columns.filter((column) => shown.shown(column));
  const isLinked = list.rows.length > 0 && list.rows.every((row) => row.to !== undefined);
  const cards = list.cards === true || (isScreen ? isPhone && isLinked : false);
  const isNarrow = !cards && isTight && !fits(list, wanted, width, Math.min(list.actions.length, 4));
  const isLines = cards || (isNarrow && isLinked);
  const open = openOf(list.actions, isNarrow);
  const hasActs = hasActions(list);
  // Rows that have a page of their own are each one line: what is cut off is read there.
  const isDense = !isLines && !isNarrow && isLinked;
  const lead = isDense ? (wanted.find((column) => column.is === 'text') ?? undefined) : undefined;
  const actsWidth = hasActs ? actsOf(list, open) : 0;
  const others = (list.bulk.length > 0 ? TICK : 0) + actsWidth;
  const of = isDense ? widthsOf(list, wanted) : null;
  const columns = of !== null && peeked !== null && isWide ? fitting(wanted, of, lead, others, width, sort) : wanted;
  const widths = of === null ? null : { of, least: leastOf(columns, of, lead, others), acts: actsWidth };
  const ticks = list.bulk.length > 0 || list.export === true;
  const picking = !ticks ? null : isLines ? (isPicking || (!isScreen && list.cards !== true) ? chosen : null) : list.bulk.length > 0 || isScreen ? chosen : null;
  const rowsLook = look === undefined || isWhole ? null : look;

  const range =
    list.rows.length === 0
      ? ''
      : isPlaced && (pages || (list.total ?? list.rows.length) > list.rows.length)
        ? `${count(first + 1)}–${count(first + list.rows.length)}${list.total === undefined ? '' : ` of ${count(list.total)}`}`
        : `${count(list.rows.length)} ${list.rows.length === 1 ? 'row' : 'rows'}${list.total === undefined || list.total === list.rows.length ? '' : ` of ${count(list.total)}`}`;

  const canSort = (isNarrow || isLines) && !isScreen && list.cards !== true && hasTools && list.rows.length > 1 && columns.some((column) => column.sortable === true);
  const toggleable = list.columns.filter((column) => column.toggleable === true);
  // There is nothing to choose columns for in a list that has no rows at all.
  const hasDisplay = !isLines && list.cards !== true && (list.rows.length > 0 || isSet) && (toggleable.length > 0 || isScreen);
  const display = hasDisplay ? <Display columns={toggleable} of={shown} hasDensity={isDense || isScreen} /> : null;
  const on = list.filters.filter(isOn).length;

  // Which row a key is for: the one that is open, the one that is stood on, or the first.
  const at = () => {
    const stood = document.activeElement?.closest('tr, .lines > li')?.querySelector('a.open')?.id;
    return list.rows.findIndex((row) => row.key === peeked || (peeked === null && `${id}-${row.key}` === stood));
  };
  const step = (by: number) => {
    const from = at();
    const to = from === -1 ? 0 : Math.max(0, Math.min(list.rows.length - 1, from + by));
    const row = list.rows[to];
    if (row === undefined) return;
    if (peeked !== null && rowsLook?.can(row) === true) {
      if (row.key === peeked) return;
      const move = () => {
        rowsLook.open(row.key);
        bringRow(id, row.key);
      };
      // What is being written about one row is not lost by looking at the next.
      if (isHeld()) leaving(move);
      else move();
    } else stand(id, row.key);
  };
  keyed.current = (event) => {
    if (event.ctrlKey || event.metaKey || event.altKey) return;
    if (event.key === 'Escape') {
      if (isTaken(event)) return;
      if (peeked !== null) closeLook();
      else if (chosen.targets.length > 0) chosen.clear();
      else return;
      event.preventDefault();
      return;
    }
    if (isTaken(event)) return;
    const inList = event.target instanceof Element && (event.target === document.body || box.current?.contains(event.target) === true);
    const key = event.key.toLowerCase();
    const by = key === 'j' ? 1 : key === 'k' ? -1 : inList ? ({ ArrowDown: 1, ArrowUp: -1 }[event.key] ?? 0) : 0;
    const row = list.rows[at()];
    if (by !== 0) step(by);
    else if (key === 'x' && row !== undefined && picking !== null) chosen.turn({ key: row.key, name: nameOf(list, row) }, !chosen.has(row.key), false, page);
    else if (key === 'e' && row !== undefined) {
      const link = row.links?.edit;
      const edit = document.querySelector<HTMLAnchorElement>('.peek a[href$="/edit"]');
      if (edit !== null) edit.click();
      else if (link !== undefined) go(link);
      else return;
    } else return;
    event.preventDefault();
  };

  const table = isLines ? (
    <Compact id={id} name={name ?? ''} list={list} columns={columns} sort={sort} page={page} chosen={picking} look={rowsLook} hasActs={hasActs && !(isScreen && list.rows.every((row) => rowsLook?.can(row) === true))} />
  ) : (
    <Rows id={id} name={name ?? ''} list={list} columns={columns} isNarrow={isNarrow} sort={sort} setSort={setSort} chosen={picking} open={open} look={rowsLook} widths={widths} />
  );
  const inside =
    error !== null ? (
      <div className="rows">
        <Trouble title="This could not be loaded" message={error.message} again={() => again()} />
      </div>
    ) : list.rows.length > 0 ? (
      table
    ) : (
      <div className="rows">
        {isSet || after !== null ? (
          <Trouble mark="search" title="Nothing matches" message={isSet ? 'Try other words, or take a filter off.' : 'There are no more rows.'}>
            <button type="button" className="button" onClick={clear}>
              {isSet ? 'Clear search and filters' : 'First page'}
            </button>
          </Trouble>
        ) : (
          <Trouble mark="empty" title={list.empty ?? 'Nothing here yet'} />
        )}
      </div>
    );
  const number = trail.length + 1;
  const all = list.total === undefined || list.per === undefined ? null : Math.max(1, Math.ceil(list.total / list.per));
  const foot = error === null && list.rows.length > 0 && (isScreen || pages || (list.total !== undefined && list.cards !== true)) && (
    <div className="foot">
      <span className="range">{range}</span>
      {!isPhone && list.summary?.map(({ value, label: of }) => (
        <span key={of}>
          <b>{value}</b> {of}
        </span>
      ))}
      {pages && (
        <div className="pages">
          {isPlaced ? (
            <Page
              label="Previous page"
              off={trail.length === 0}
              go={() => {
                const last = trail.at(-1);
                if (last !== undefined) turn(changed(query, { after: last.after === '' ? null : last.after }), trail.slice(0, -1));
              }}
            >
              <MarkOf mark="back" />
            </Page>
          ) : (
            <button type="button" className="button small" onClick={() => turn(changed(query, {}), [])}>
              First page
            </button>
          )}
          {isPlaced && <span>{all === null ? `Page ${count(number)}` : `Page ${count(number)} of ${count(all)}`}</span>}
          <Page label="Next page" off={list.next === null || old} go={() => turn(changed(query, { after: list.next }), isPlaced ? [...trail, { after: after ?? '', rows: list.rows.length }] : [])}>
            <MarkOf mark="forward" />
          </Page>
        </div>
      )}
    </div>
  );
  const exports = (keys: string[] | null) => void take(resource, list, query, columns, keys);
  const bar = ticks && <Bar acts={list.bulk} chosen={chosen} page={page} most={isPhone || isTight ? 2 : 4} take={list.export === true ? () => exports(chosen.targets.map(({ key }) => key)) : null} stop={() => (chosen.clear(), pick(false))} />;
  const says = (
    <p className="sr-only" role="status">
      {old || busy ? '' : list.rows.length === 0 ? 'No rows' : `${range} shown`}
    </p>
  );
  const search = hasTools && list.search !== undefined && (
    <Search
      value={q}
      placeholder={list.search}
      name={name ?? ''}
      hint={isScreen}
      change={(text, isMore) => set(changed(query, { q: text === '' ? null : text }), { replace: isMore })}
      down={() => stand(id, list.rows[0]?.key ?? '')}
    />
  );
  const pills = hasTools && list.filters.length > 0 && (
    <div className="pills">
      <Filters filters={list.filters} whose={place} counted={counted === null ? null : `${counted}?${withoutPage(query)}`} set={setFilter} />
      {isSet && (list.filters.filter(isOn).length > 1 || (q !== '' && list.filters.some(isOn))) && (
        <button type="button" className="link" onClick={clear}>
          Clear all
        </button>
      )}
    </div>
  );

  if (isScreen) {
    const hasViews = list.views !== undefined || list.filters.length > 0 || list.search !== undefined;
    return (
      <Around place={place} done={done} icons={list.icons}>
        <section className={`screen list d-${density}`} aria-label={name} aria-busy={busy}>
          <Title text={name ?? ''} says={list.text} panel={panel} total={counts?.all} isList>
            {list.export === true && !isPhone && (
              <button type="button" className="button" onClick={() => exports(null)}>
                <MarkOf mark="download" />
                <span>Export</span>
              </button>
            )}
            {heads}
          </Title>
          {hasViews && <Views name={name ?? ''} list={list} usual={order.current ?? list.sort} query={query} counts={counts} own={own} keep={keepOwn} set={(next) => set(next)} />}
          {(search || pills || display) && (
            <div className="tools">
              {search}
              {isPhone ? (
                <button type="button" className={`button filters ${on > 0 ? 'set' : ''}`} aria-haspopup="dialog" aria-label={`Filter and sort${on > 0 ? `, ${on} set` : ''}`} onClick={() => filterBy(true)}>
                  <MarkOf mark="filter" />
                  <span>{on > 0 ? on : 'Filter'}</span>
                </button>
              ) : (
                <>
                  {pills}
                  {display !== null && <div className="end">{display}</div>}
                </>
              )}
            </div>
          )}
          {busy && <div className="busy" />}
          {says}
          <div ref={put} tabIndex={-1} className="scroll" data-scroller>
            {inside}
            {isPhone && foot}
          </div>
          {!isPhone && foot}
          {bar}
          {isFiltering && isPhone && (
            <FilterSheet
              list={list}
              columns={columns}
              place={place}
              counted={counted === null ? null : `${counted}?${withoutPage(query)}`}
              sort={sort}
              setFilter={setFilter}
              setSort={setSort}
              clear={clear}
              close={() => filterBy(false)}
              picking={ticks ? { is: isPicking, turn: () => (chosen.clear(), pick(!isPicking), filterBy(false)) } : null}
              take={list.export === true ? () => exports(null) : null}
            />
          )}
        </section>
        {peeked !== null && look !== undefined && (
          <Peek
            // Each row begins with nothing of the one before.
            key={peeked}
            path={`${path}/${encodeURIComponent(peeked)}`}
            name={list.one ?? name ?? ''}
            row={list.rows.find((row) => row.key === peeked)}
            list={list}
            step={step}
            canStep={{ back: at() > 0, on: at() < list.rows.length - 1 }}
            close={closeLook}
            isOver={!isWide}
          />
        )}
      </Around>
    );
  }
  return (
    <Around place={place} done={done} icons={list.icons}>
      <section ref={put} tabIndex={-1} className={`card list ${isTight ? 'tight' : ''} ${isDense ? `d-${density}` : ''}`} aria-labelledby={name === undefined ? undefined : title} aria-busy={busy}>
        <div className="head">
          <Named id={title} title={name} text={list.text} />
          <Stale message={stale} again={() => again()} />
          {heads}
          {display}
          {more}
        </div>
        {busy && <div className="busy" />}
        {says}
        {(search || pills || canSort) && (
          <div className="tools">
            {search}
            {pills}
            {canSort && (
              <div className="end">
                <SortBy columns={columns} sort={sort} set={setSort} />
              </div>
            )}
          </div>
        )}
        {inside}
        {bar}
        {foot}
      </section>
    </Around>
  );
}

const withoutPage = (query: string): string => changed(query, { sort: null });

function Around({ place, done, icons, children }: { place: Place; done: (asked: Asking, answer: Done) => void; icons: Answer['icons']; children: ReactNode }) {
  return (
    <Icons icons={icons}>
      <Acting place={place} done={done}>
        {children}
      </Acting>
    </Icons>
  );
}

const rowOf = (id: string, key: string): HTMLElement | null => document.getElementById(`${id}-${key}`);
/** Brings a row into sight, with what stands over the rows left free. */
const bringRow = (id: string, key: string): void => rowOf(id, key)?.closest('tr, li')?.scrollIntoView({ block: 'nearest' });
/** Goes to the link of a row. */
function stand(id: string, key: string): void {
  rowOf(id, key)?.focus({ preventScroll: true });
  bringRow(id, key);
}

/** What can be done with the rows that are chosen. It stays in sight while one looks through them. */
function Bar({ acts, chosen, page, most, take: takes, stop }: { acts: Answer['bulk']; chosen: ChosenRows; page: Target[]; most: number; take: (() => void) | null; stop: () => void }) {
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
          <span>{says}</span>
          <hr />
          {acts.length > 0 && <Acts acts={acts} at="bulk" targets={targets} most={most} />}
          {takes !== null && (
            <button type="button" className="button" onClick={takes}>
              <MarkOf mark="download" />
              <span>Export</span>
            </button>
          )}
          <button type="button" className="plain" aria-label="Choose none" data-tip="Choose none" onClick={stop}>
            <MarkOf mark="close" />
          </button>
        </div>
      )}
    </>
  );
}

/** A button that leads nowhere for now stays where it is, so that whoever stands on it does too. */
function Page({ label, off, go: goes, children }: { label: string; off: boolean; go: () => void; children: ReactNode }) {
  return (
    <button type="button" className="plain" aria-label={label} aria-disabled={off} onClick={() => off || goes()}>
      {children}
    </button>
  );
}

/** How wide a list is, guessed before it is first drawn. What it is measured on is another element once its rows are there. */
function useWidth() {
  const box = useRef<HTMLElement | null>(null);
  const [on, setOn] = useState<HTMLElement | null>(null);
  const [width, setWidth] = useState(() => innerWidth);
  const put = useCallback((element: HTMLElement | null) => {
    box.current = element;
    setOn(element);
  }, []);
  useLayoutEffect(() => {
    if (on === null) return;
    const measure = () => setWidth(on.clientWidth || NARROW);
    measure();
    const watch = new ResizeObserver(measure);
    watch.observe(on);
    return () => watch.disconnect();
  }, [on]);
  return [width, box, put] as const;
}
