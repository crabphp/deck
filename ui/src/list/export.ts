import { Dropped, fileOf, said } from '../api';
import { tell } from '../parts/told';
import type { Column, Export } from '../protocol';
import { filterName, get } from './query';
import type { List } from '../protocol';

/** Saves the rows of a list as a file: those that are chosen, or all there are for what is asked, with the columns that are seen. */
export async function take(resource: string, list: List, query: string, columns: Column[], keys: string[] | null): Promise<void> {
  const filter = Object.fromEntries(list.filters.flatMap((one) => (get(query, filterName(one)) === null ? [] : [[one.name, get(query, filterName(one)) ?? '']])));
  const asked: Export = {
    ...(get(query, 'q') === null ? {} : { q: get(query, 'q') ?? '' }),
    ...(get(query, 'sort') === null ? {} : { sort: get(query, 'sort') ?? '' }),
    filter,
    columns: columns.map(({ name }) => name),
    ...(keys === null ? {} : { keys }),
  };
  try {
    const file = await fileOf(`/export/${encodeURIComponent(resource)}`, asked);
    const address = URL.createObjectURL(file);
    Object.assign(document.createElement('a'), { href: address, download: `${resource}.csv` }).click();
    setTimeout(() => URL.revokeObjectURL(address), 10_000);
    const count = keys?.length ?? list.total;
    tell(count === undefined ? `Exported ${list.title}` : `Exported ${count.toLocaleString('en')} ${count === 1 ? 'row' : 'rows'}`);
  } catch (failure) {
    if (!(failure instanceof Dropped)) tell(`Not exported. ${said(failure)}`, 'bad');
  }
}
