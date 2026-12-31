import type { Filter, List, View } from '../protocol';

/**
 * A list's query with something of it changed; null takes a part out.
 * Whatever changes, the pages begin anew, as a cursor belongs to one order of one set of rows.
 */
export function changed(query: string, change: Record<string, string | null>): string {
  const all = new URLSearchParams(query);
  for (const [name, value] of Object.entries({ after: null, ...change })) {
    if (value === null) all.delete(name);
    else all.set(name, value);
  }
  // Brackets and commas may stand in a query as they are, and an address is read by people too.
  return all.toString().replaceAll('%5B', '[').replaceAll('%5D', ']').replaceAll('%2C', ',');
}

export const get = (query: string, name: string): string | null => new URLSearchParams(query).get(name);

export const filterName = (filter: Filter): string => `filter[${filter.name}]`;

const BETWEEN = ',';
/** What is chosen in a filter: none, one, or several. */
export const chosenIn = (filter: Filter): string[] => (filter.value === null ? [] : filter.many === true ? filter.value.split(BETWEEN) : [filter.value]);
export const joined = (values: string[]): string | null => (values.length === 0 ? null : values.join(BETWEEN));

/** What a filter offers that has a few choices. */
export const optionsOf = (filter: Filter): { value: string; label: string }[] =>
  filter.is === 'yes-no' ? [{ value: 'yes', label: 'Yes' }, { value: 'no', label: 'No' }] : filter.is === 'toggle' ? [{ value: '1', label: filter.label }] : (filter.options ?? []);

/** What a filter is set to, in words. */
export function saysOf(filter: Filter): string {
  const chosen = chosenIn(filter);
  const labels = chosen.map((value) => optionsOf(filter).find((option) => option.value === value)?.label ?? value);
  return labels.length > 2 ? `${labels.length} chosen` : labels.join(', ');
}

/** What a list is asked for by a query, whichever way it is written: what is left out is as the list has it by itself. */
export function meaning(query: string, filters: List['filters'], sort: string | null): string {
  const asked = new URLSearchParams(query);
  const by = filters.map((filter) => {
    const value = asked.get(filterName(filter)) ?? filter.default ?? '';
    return filter.many === true ? value.split(BETWEEN).sort().join(BETWEEN) : value;
  });
  return JSON.stringify([asked.get('q') ?? '', asked.get('sort') ?? sort, by]);
}

/** What of a query a view keeps: the words, the filters and the order, and not the page. */
export const kept = (query: string): string => changed(query, { open: null });

export const isView = (view: unknown): view is View => typeof view === 'object' && view !== null && typeof (view as View).label === 'string' && typeof (view as View).query === 'string';
