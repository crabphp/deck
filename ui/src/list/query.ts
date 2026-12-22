import type { Filter } from '../protocol';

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
  // Brackets may stand in a query as they are, and an address is read by people too.
  return all.toString().replaceAll('%5B', '[').replaceAll('%5D', ']');
}

export const get = (query: string, name: string): string | null => new URLSearchParams(query).get(name);

export const filterName = (filter: Filter): string => `filter[${filter.name}]`;

/** What a filter is set to, in words. */
export function saysOf(filter: Filter): string {
  if (filter.is === 'yes-no') return filter.value === 'yes' ? 'Yes' : 'No';
  return filter.options?.find((option) => option.value === filter.value)?.label ?? filter.value ?? '';
}
