import { useRef, useState, type RefObject } from 'react';
import { saysPlace, type Place } from '../act/doing';
import { useAnswer } from '../answer';
import { MarkOf } from '../Marks';
import { Menu } from '../parts/Menu';
import type { Column, Counts, Filter } from '../protocol';
import { chosenIn, joined, optionsOf, saysOf } from './query';
import { SearchFilter } from './SearchFilter';

/** Choices that stand beside each other in sight: a few short ones, of a filter that always has one. */
const FEW = 4;
const SHORT = 44;

interface Props {
  filters: Filter[];
  /** The list, chart or page they are of, as the server is asked for what one that searches offers. */
  whose: Place;
  /** Where the server says how many rows each choice would leave, up to the filter's name; null where it does not. */
  counted?: string | null;
  /** Called with null to take a filter off. */
  set: (filter: Filter, value: string | null) => void;
}

export function Filters({ filters, whose, counted = null, set }: Props) {
  const of = new URLSearchParams(saysPlace(whose)).toString();
  return filters.map((filter) => <One key={filter.name} filter={filter} whose={of} counted={counted} set={(value) => set(filter, value)} />);
}

/** How many rows each choice of a filter would leave, asked for once it is looked at. */
export function useCounts(counted: string | null, filter: Filter, isOpen: boolean): Record<string, number> {
  const { answer } = useAnswer<Counts>(counted === null || !isOpen || filter.search === true || filter.is === 'toggle' ? null : `${counted}&${new URLSearchParams({ of: filter.name })}`);
  return answer?.options ?? {};
}

/** A filter is one thing in the bar: a quiet outline until it is set, and then a pill that says to what. */
function One({ filter, whose, counted, set }: { filter: Filter; whose: string; counted: string | null; set: (value: string | null) => void }) {
  const control = useRef<HTMLElement>(null);
  const [isOpen, setOpen] = useState(false);
  const counts = useCounts(counted, filter, isOpen);
  // One that always has a value says nothing by having one, and cannot be taken off.
  const isKept = filter.kept === true;
  const isSet = filter.value !== null && !isKept;
  const options = optionsOf(filter);
  if (isKept && filter.search !== true && options.length <= FEW && options.reduce((sum, { label }) => sum + label.length, 0) <= SHORT) {
    return (
      <div className="segments" role="group" aria-label={filter.label}>
        {options.map(({ value, label }) => (
          <button key={value} type="button" aria-pressed={value === filter.value} onClick={() => value === filter.value || set(value)}>
            {label}
          </button>
        ))}
      </div>
    );
  }
  const off = isSet && (
    <button
      type="button"
      className="off"
      aria-label={`Remove the filter ${filter.label}`}
      onClick={() => {
        set(null);
        // This button goes, and whoever pressed it by keyboard stays at the filter.
        control.current?.focus();
      }}
    >
      <MarkOf mark="close" />
    </button>
  );
  const face = (
    <>
      {!isSet && !isKept && <MarkOf mark="plus" />}
      <span className="words">{isKept ? saysOf(filter) : filter.label}</span>
      {isKept && <MarkOf mark="chevron" />}
      {isSet && filter.is !== 'toggle' && (
        <>
          <i aria-hidden="true" />
          <b>{saysOf(filter)}</b>
        </>
      )}
    </>
  );
  const around = `filter ${isSet ? 'set' : ''} ${isKept ? 'kept-on' : ''}`;
  if (filter.is === 'toggle') {
    return (
      <div className={around}>
        <button ref={control as RefObject<HTMLButtonElement | null>} type="button" className="face" aria-pressed={isSet} onClick={() => set(isSet ? null : '1')}>
          {face}
        </button>
        {off}
      </div>
    );
  }
  if (filter.search === true) {
    return (
      <div className={around}>
        <SearchFilter filter={filter} whose={whose} control={control} face={face} set={set} />
        {off}
      </div>
    );
  }
  const chosen = chosenIn(filter);
  return (
    <div className={around}>
      <Menu className="face" label={`Filter by ${filter.label}`} name={`Filter by ${filter.label}${isSet || isKept ? `: ${saysOf(filter)}` : ''}`} opener={control as RefObject<HTMLButtonElement | null>} toggled={setOpen} button={face}>
        <Options filter={filter} counts={counts} set={set} chosen={chosen} />
      </Menu>
      {off}
    </div>
  );
}

function Options({ filter, chosen, counts, set }: { filter: Filter; chosen: string[]; counts: Record<string, number>; set: (value: string | null) => void }) {
  const isMany = filter.many === true;
  return (
    <>
      {optionsOf(filter).map(({ value, label }) => {
        const isChosen = chosen.includes(value);
        const count = counts[value];
        return (
          <label key={value} className="choice">
            <input
              type={isMany ? 'checkbox' : 'radio'}
              className={`tick ${isMany ? '' : 'round'}`}
              name={`filter-${filter.name}`}
              checked={isChosen}
              onChange={() => set(isMany ? joined(turned(filter, value)) : value)}
              // One that is chosen already is what was wanted.
              onClick={(event) => !isMany && event.detail > 0 && event.currentTarget.closest<HTMLElement>('[popover]')?.hidePopover()}
            />
            {label}
            {count !== undefined && <span className="count">{count.toLocaleString('en')}</span>}
          </label>
        );
      })}
      {chosen.length > 0 && filter.kept !== true && (
        <>
          <hr />
          <button
            type="button"
            className="choice"
            onClick={(event) => {
              event.currentTarget.closest<HTMLElement>('[popover]')?.hidePopover();
              set(null);
            }}
          >
            Clear
          </button>
        </>
      )}
    </>
  );
}

/** What is chosen with one more or one less, in the order they are offered. */
export function turned(filter: Filter, value: string): string[] {
  const chosen = new Set(chosenIn(filter));
  if (!chosen.delete(value)) chosen.add(value);
  return optionsOf(filter)
    .map((option) => option.value)
    .filter((one) => chosen.has(one));
}

/** The same filters as boxes to press, for a phone, where all of them stand under one another. */
export function Boxes({ filters, whose, counted = null, set }: Props) {
  const of = new URLSearchParams(saysPlace(whose)).toString();
  return filters.map((filter) => <Boxed key={filter.name} filter={filter} whose={of} counted={counted} set={(value) => set(filter, value)} />);
}

function Boxed({ filter, whose, counted, set }: { filter: Filter; whose: string; counted: string | null; set: (value: string | null) => void }) {
  const counts = useCounts(counted, filter, true);
  const control = useRef<HTMLElement>(null);
  const chosen = chosenIn(filter);
  return (
    <section className="boxed" aria-label={filter.label}>
      {filter.is !== 'toggle' && <h3>{filter.label}</h3>}
      {filter.search === true ? (
        <div className={`filter ${chosen.length > 0 ? 'set' : ''}`}>
          <SearchFilter filter={filter} whose={whose} control={control} face={<span className="words">{chosen.length > 0 ? saysOf(filter) : 'Any'}</span>} set={set} />
          {chosen.length > 0 && (
            <button type="button" className="off" aria-label={`Remove the filter ${filter.label}`} onClick={() => set(null)}>
              <MarkOf mark="close" />
            </button>
          )}
        </div>
      ) : (
        <div className="boxes">
          {optionsOf(filter).map(({ value, label }) => {
            const isChosen = chosen.includes(value);
            return (
              <button key={value} type="button" aria-pressed={isChosen} onClick={() => set(filter.many === true ? joined(turned(filter, value)) : isChosen && filter.kept !== true ? null : value)}>
                {label}
                {counts[value] !== undefined && <small>{counts[value].toLocaleString('en')}</small>}
              </button>
            );
          })}
        </div>
      )}
    </section>
  );
}

/** The order as boxes to press: the one that is chosen turns round when it is pressed again. */
export function SortBoxes({ columns, sort, set }: { columns: Column[]; sort: string | null; set: (sort: string) => void }) {
  const sortable = columns.filter((column) => column.sortable === true);
  if (sortable.length === 0) return null;
  return (
    <section className="boxed" aria-label="Sort by">
      <h3>Sort by</h3>
      <div className="boxes">
        {sortable.map(({ name, label }) => {
          const isUp = sort === name;
          const isOn = isUp || sort === `-${name}`;
          return (
            <button key={name} type="button" aria-pressed={isOn} onClick={() => set(isUp ? `-${name}` : name)}>
              {label}
              {isOn && <MarkOf mark="ascending" className={isUp ? '' : 'turned'} />}
              {isOn && <span className="sr-only">{isUp ? ', ascending' : ', descending'}</span>}
            </button>
          );
        })}
      </div>
    </section>
  );
}

/** Where rows are cards there are no heads to press, so the order is a choice of its own. */
export function SortBy({ columns, sort, set }: { columns: Column[]; sort: string | null; set: (sort: string) => void }) {
  const sortable = columns.filter((column) => column.sortable === true);
  if (sortable.length === 0) return null;
  const now = sortable.find((column) => column.name === sort?.replace(/^-/, ''));
  return (
    <div className="filter kept-on native">
      <span className="face" aria-hidden="true">
        <span className="words">{now === undefined ? 'Sort' : now.label}</span>
        <MarkOf mark={now === undefined ? 'chevron' : 'ascending'} className={sort?.startsWith('-') === true ? 'turned' : ''} />
      </span>
      <select aria-label="Sort by" value={now === undefined ? '' : (sort ?? '')} onChange={(event) => set(event.target.value)}>
        {now === undefined && <option value="">Sort by…</option>}
        {sortable.flatMap((column) => [
          <option key={column.name} value={column.name}>
            {column.label}, ascending
          </option>,
          <option key={`-${column.name}`} value={`-${column.name}`}>
            {column.label}, descending
          </option>,
        ])}
      </select>
    </div>
  );
}

