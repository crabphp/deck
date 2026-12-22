import { createContext } from 'react';
import type { Place } from '../act/doing';

/** The screen that parts stand on, which says whose parts they are. */
export interface Where {
  /** What their actions are sent with, beside the part's own id. */
  place: Place;
  /** What every part of it is asked for with: the row, or the page and what all of it is narrowed by. */
  query: string;
  /** The kind of screen, whichever row it shows. */
  kind: string;
}

export const WhereContext = createContext<Where>({ place: {}, query: '', kind: '' });

/** What an address says of a row, "/r/players/7/edit", or of a page, "/p/growth", with the filters of that. */
export function whereOf(path: string, filters: string): Where {
  const [, kind, name = '', key] = path.split('/').map(decodeURIComponent);
  if (kind === 'p') {
    const query = new URLSearchParams({ page: name });
    const on: Record<string, string> = {};
    for (const [filter, value] of new URLSearchParams(filters)) {
      const of = filter.slice('filter['.length, -1);
      on[of] = value;
      query.append(`on[${of}]`, value);
    }
    return { place: { page: name, ...(Object.keys(on).length === 0 ? {} : { on }) }, query: query.toString(), kind: `p/${name}` };
  }
  const isRow = key !== undefined && key !== 'new';
  return {
    place: { resource: name, ...(isRow ? { owner: key } : {}) },
    query: new URLSearchParams({ resource: name, ...(isRow ? { key } : {}) }).toString(),
    kind: `r/${name}`,
  };
}

/** What a page is narrowed by, out of all that an address may have. */
export function filtersOf(query: string): string {
  const filters = new URLSearchParams([...new URLSearchParams(query)].filter(([name]) => /^filter\[.+\]$/.test(name)));
  return filters.toString().replaceAll('%5B', '[').replaceAll('%5D', ']');
}
