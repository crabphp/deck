import { useRef, type RefObject } from 'react';
import { MarkOf } from '../Marks';
import type { Place } from '../act/doing';
import type { Column, Filter } from '../protocol';
import { saysOf } from './query';
import { SearchFilter } from './SearchFilter';

/**
 * @param whose The list, chart or page they are of, as the server is asked for what one that searches offers.
 * @param set Called with null to take a filter off.
 */
export function Filters({ filters, whose, set }: { filters: Filter[]; whose: Place; set: (filter: Filter, value: string | null) => void }) {
  const of = new URLSearchParams({ ...whose } as Record<string, string>).toString();
  return filters.map((filter) => <One key={filter.name} filter={filter} whose={of} set={(value) => set(filter, value)} />);
}

/**
 * A filter is the choice and the chip in one. The choice is the browser's
 * own, laid over the words, so that a phone and a keyboard have what they know.
 */
function One({ filter, whose, set }: { filter: Filter; whose: string; set: (value: string | null) => void }) {
  const control = useRef<HTMLElement>(null);
  // One that always has a value says nothing by having one, and cannot be taken off.
  const isKept = filter.kept === true;
  const isSet = filter.value !== null && !isKept;
  const off = isSet && (
    <button
      type="button"
      className="plain off"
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
  if (filter.is === 'toggle') {
    return (
      <div className={`filter ${isSet ? 'set' : ''}`}>
        <button ref={control as RefObject<HTMLButtonElement | null>} type="button" className="face" aria-pressed={isSet} onClick={() => set(isSet ? null : '1')}>
          <span className="words">{filter.label}</span>
        </button>
        {off}
      </div>
    );
  }
  if (filter.search === true) {
    return (
      <div className={`filter ${isSet ? 'set' : ''}`}>
        <SearchFilter filter={filter} whose={whose} control={control} set={set} />
        {off}
      </div>
    );
  }
  const options = filter.is === 'yes-no' ? [{ value: 'yes', label: 'Yes' }, { value: 'no', label: 'No' }] : (filter.options ?? []);
  return (
    <div className={`filter ${isSet ? 'set' : ''}`}>
      <span className="face" aria-hidden="true">
        <span className="words">{filter.value === null ? filter.label : isKept ? saysOf(filter) : `${filter.label}: ${saysOf(filter)}`}</span>
        {!isSet && <MarkOf mark="chevron" />}
      </span>
      <select ref={control as RefObject<HTMLSelectElement | null>} aria-label={`Filter by ${filter.label}`} value={filter.value ?? ''} onChange={(event) => set(event.target.value === '' ? null : event.target.value)}>
        {(!isKept || filter.value === null) && <option value="">Any</option>}
        {options.map((option) => (
          <option key={option.value} value={option.value}>
            {option.label}
          </option>
        ))}
      </select>
      {off}
    </div>
  );
}

/** Where rows are cards there are no heads to press, so the order is a choice of its own. */
export function SortBy({ columns, sort, set }: { columns: Column[]; sort: string | null; set: (sort: string) => void }) {
  const sortable = columns.filter((column) => column.sortable === true);
  if (sortable.length === 0) return null;
  const now = sortable.find((column) => column.name === sort?.replace(/^-/, ''));
  return (
    <div className="filter">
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
