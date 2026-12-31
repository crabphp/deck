import { act } from 'react';
import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { go, here } from '../src/address';
import { forgetAnswers } from '../src/answer';
import { ListScreen } from '../src/list/ListScreen';
import { changed } from '../src/list/query';
import { Rows } from '../src/list/Rows';
import type { List, Screen as Answer } from '../src/protocol';
import { Screen } from '../src/Screen';
import { comeIntoView, draw, type } from './setup';

const read = <Kind,>(name: string): Kind => JSON.parse(readFileSync(`${import.meta.dirname}/../../tests/protocol/${name}.json`, 'utf8')) as Kind;

/** Each question the interface asked, answered when the test says so. */
let asked: { path: string; answer: (body: unknown, status?: number) => Promise<void> }[] = [];
/** What is asked beside the rows is told apart: how many there are of each kind. */
const isCount = ({ path }: { path: string }) => path.startsWith('/api/counts/');
const last = () => asked.findLast((one) => !isCount(one)) ?? expect.fail('Nothing was asked.');
const rowsAsked = () => asked.filter((one) => !isCount(one));
const wait = (time: number) => act(async () => void (await vi.advanceTimersByTimeAsync(time)));
const button = (page: Element, name: string) => {
  const found = [...page.querySelectorAll<HTMLElement>('button, a, select')].find((one) => (one.getAttribute('aria-label') ?? one.textContent) === name);
  return found ?? expect.fail(`There is no "${name}".`);
};
const press = (page: Element, name: string) => act(async () => button(page, name).click());
const rows = (page: Element) => [...page.querySelectorAll('tbody tr')].map((row) => row.querySelector('a.open')?.textContent);
/** The list as PHP writes it, with a filter of each kind that is not in it. */
const some = (change: Partial<List> = {}): List => {
  const list = read<List>('list');
  const plan = list.filters.find(({ name }) => name === 'plan') ?? expect.fail('There is no plan.');
  return {
    ...list,
    filters: [plan, { is: 'yes-no', name: 'banned_at', label: 'Banned', value: null }, { is: 'toggle', name: 'no_games', label: 'Without games', value: null }],
    ...change,
  };
};

beforeEach(() => {
  vi.useFakeTimers();
  forgetAnswers();
  localStorage.clear();
  asked = [];
  vi.stubGlobal(
    'fetch',
    (path: string, { signal }: { signal?: AbortSignal }) =>
      new Promise<Response>((resolve, reject) => {
        signal?.addEventListener('abort', () => reject(new Error('Aborted.')));
        asked.push({
          path: decodeURIComponent(path),
          answer: async (body, status = 200) => {
            await act(async () => {
              resolve(new Response(JSON.stringify(body), { status }));
              await vi.advanceTimersByTimeAsync(0);
            });
          },
        });
      }),
  );
});
afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

async function open(address = '/r/players', list = some()) {
  go(address, { replace: true });
  const page = await draw(<ListScreen path="/r/players" label="Players" panel="Deck" />);
  await last().answer(list);
  return page;
}

describe('a list', () => {
  it('asks for what its address says, and draws each column and row', async () => {
    const list = some();
    const page = await open('/r/players?q=ada&sort=-seen_at&filter[plan]=pro');
    expect(asked[0]?.path).toBe('/api/r/players?q=ada&sort=-seen_at&filter[plan]=pro');
    const heads = [...page.querySelectorAll('th:not(.ticking, .acting)')].map((head) => head.textContent);
    expect(heads).toEqual(list.columns.filter((column) => column.off !== true).map((column) => column.label + (column.help === undefined ? '' : ` (${column.help})`)));
    expect(page.querySelectorAll('tbody tr')).toHaveLength(list.rows.length);
    expect(page.querySelector('th[aria-sort]')?.textContent).toBe('Last seen');
    expect(page.querySelector('th[aria-sort]')?.getAttribute('aria-sort')).toBe('descending');
    expect(page.querySelector<HTMLAnchorElement>('a.open')?.getAttribute('href')).toBe('/r/players/1');
    expect(page.querySelector<HTMLInputElement>('.search input')?.value).toBe('ada');
  });

  it('keeps the old rows until the new ones are there, and uses only the last answer', async () => {
    const page = await open();
    const before = rows(page);
    await press(page, 'Player');
    expect(here()).toBe('/r/players?sort=name');
    expect(rows(page)).toEqual(before);
    const first = last();
    await press(page, 'Player');
    expect(here()).toBe('/r/players?sort=-name');
    await last().answer(some({ rows: some().rows.slice(0, 1), sort: '-name' }));
    await first.answer(some({ rows: [], sort: 'name' }));
    expect(rows(page)).toHaveLength(1);
  });

  it('searches after a pause, and a word is one step in the history', async () => {
    const page = await open('/r/players?after=abc');
    const steps = history.length;
    const field = page.querySelector('.search input');
    await type(field, 'a');
    await type(field, 'ad');
    await wait(249);
    expect(rowsAsked()).toHaveLength(1);
    await wait(1);
    expect(last().path).toBe('/api/r/players?q=ad');
    await type(field, 'ada');
    await wait(250);
    expect(here()).toBe('/r/players?q=ada');
    expect(history.length).toBe(steps + 1);
  });

  it('keeps what is being typed when the answer to the start of it comes', async () => {
    const page = await open();
    const field = page.querySelector<HTMLInputElement>('.search input');
    await type(field, 'a');
    await wait(250);
    await type(field, 'ad');
    await last().answer(some());
    expect(field?.value).toBe('ad');
  });

  it('keeps a filter that was set while the search waited', async () => {
    const page = await open('/r/players', some({ filters: some().filters.map((filter) => ({ ...filter, value: null })) }));
    await type(page.querySelector('.search input'), 'ada');
    await press(page, 'Without games');
    await wait(250);
    expect(here()).toBe('/r/players?filter[no_games]=1&q=ada');
  });

  it('takes a default off with an empty value, and any other out of the address', async () => {
    const page = await open('/r/players');
    await press(page, 'Remove the filter Plan');
    expect(here()).toBe('/r/players?filter[plan]=');
    await last().answer(some({ filters: some().filters.map((filter) => ({ ...filter, value: null })) }));
    await act(async () => [...page.querySelectorAll<HTMLElement>('[aria-label="Filter by Banned"] label')].find((one) => one.textContent === 'Yes')?.querySelector('input')?.click());
    expect(here()).toBe('/r/players?filter[plan]=&filter[banned_at]=yes');
    await last().answer(some({ filters: some().filters.map((filter) => ({ ...filter, value: filter.is === 'yes-no' ? 'yes' : null })) }));
    expect(page.textContent).toContain('BannedYes');
    await press(page, 'Remove the filter Banned');
    expect(here()).toBe('/r/players?filter[plan]=');
  });

  it('goes to the next page and to the one before, and says which rows these are', async () => {
    const page = await open('/r/players', some({ next: 'two', total: 2000 }));
    const many = some().rows.length;
    expect(page.querySelector('.foot')?.textContent).toContain(`1–${many} of 2,000`);
    await press(page, 'Next page');
    expect(here()).toBe('/r/players?after=two');
    await last().answer(some({ next: null, total: 2000 }));
    expect(page.querySelector('.foot')?.textContent).toContain(`${many + 1}–${many * 2} of 2,000`);
    expect(button(page, 'Next page').getAttribute('aria-disabled')).toBe('true');
    await press(page, 'Previous page');
    expect(here()).toBe('/r/players');
  });

  it('offers the first page when it was opened in the middle', async () => {
    const page = await open('/r/players?after=two');
    expect(page.querySelector('.foot')?.textContent).not.toContain('–');
    await press(page, 'First page');
    expect(here()).toBe('/r/players');
  });

  it('hides and shows only the columns that may be, and remembers it', async () => {
    const columns = some().columns.filter((column) => column.toggleable === true);
    const shown = columns.findIndex((column) => column.off !== true);
    const hidden = columns.findIndex((column) => column.off === true);
    const page = await open();
    const heads = (where: Element) => [...where.querySelectorAll('th')].map((head) => head.textContent);
    expect([...page.querySelectorAll('[aria-label=Display] label')].map((label) => label.textContent)).toEqual(columns.map((column) => column.label));
    expect(heads(page)).toContain(columns[shown]?.label);
    expect(heads(page)).not.toContain(columns[hidden]?.label);
    for (const index of [shown, hidden]) await act(async () => page.querySelectorAll<HTMLInputElement>('[aria-label=Display] input')[index]?.click());
    const again = await open();
    expect(heads(again)).not.toContain(columns[shown]?.label);
    expect(heads(again)).toContain(columns[hidden]?.label);
  });

  it('says when nothing matches and clears it, and when there is nothing at all', async () => {
    const page = await open('/r/players?q=zzz', some({ rows: [], next: null }));
    expect(page.textContent).toContain('Nothing matches');
    await press(page, 'Clear search and filters');
    expect(here()).toBe('/r/players?filter[plan]=');
    const empty = read<List>('list-empty');
    await last().answer({ ...empty, empty: 'Nobody needs help.', filters: empty.filters.map((filter) => ({ ...filter, value: null })) });
    expect(page.textContent).toContain('Nobody needs help.');
  });

  it('says what went wrong and asks again', async () => {
    const page = await open();
    await press(page, 'Player');
    await last().answer({ error: { status: 500, message: 'Broken.' } }, 500);
    expect(page.querySelector('[role=alert]')?.textContent).toContain('Broken.');
    await press(page, 'Try again');
    await last().answer(some());
    expect(rows(page)).toHaveLength(some().rows.length);
  });

  it('offers the whole list when the address asks for what is not there', async () => {
    go('/r/players?sort=secret', { replace: true });
    const page = await draw(<ListScreen path="/r/players" label="Players" panel="Deck" />);
    await last().answer({ error: { status: 422, message: 'No sort "secret".' } }, 422);
    await press(page, 'Show the whole list');
    expect(here()).toBe('/r/players');
  });

  it('gives a row that has no words a link all the same', async () => {
    const page = await open('/r/players', some({ rows: [{ key: '9', to: '/r/players/9', can: [], cells: some().columns.map(() => null) }] }));
    expect(page.querySelector('a.open')?.textContent).toBe('Open 9');
  });

  it('heads a card with a link only where the row has no page of its own', async () => {
    const list = some();
    const columns = [{ name: 'player', label: 'Player', is: 'text' as const }, { name: 'shop', label: 'Shop', is: 'text' as const }];
    const row = { key: '1', cells: [{ text: 'ada', link: '/r/players/1' }, { text: 'web' }], can: [] };
    const head = async (to?: string) => {
      const rows = [to === undefined ? row : { ...row, to }];
      const page = await draw(<Rows id="x" name="Paid" list={{ ...list, columns, actions: [], rows }} columns={columns} isNarrow sort={null} setSort={() => undefined} chosen={null} open={new Set()} />);
      return page.querySelector('.cards .first')?.textContent;
    };
    expect(await head()).toBe('ada');
    expect(await head('/r/sales/1')).toBe('web');
  });

  it('leaves the panel for a whole address', async () => {
    const page = await open('/r/players', some({ rows: [{ key: '9', to: 'https://example.com/9', can: [], cells: some().columns.map(() => ({ text: 'A' })) }] }));
    expect(page.querySelector('a.open')?.getAttribute('href')).toBe('https://example.com/9');
  });
});

describe('a list inside a screen', () => {
  const screen: Answer = { title: 'Ada', actions: [], blocks: [{ is: 'related', id: '3', title: 'Games' }] };

  it('is asked for when it is seen, and keeps its setting out of the address', async () => {
    go('/r/players/1', { replace: true });
    let page = await draw(<Screen path="/r/players/1" from={undefined} panel="Deck" />);
    await last().answer(screen);
    expect(asked).toHaveLength(1);
    expect(page.querySelector('h2')?.textContent).toBe('Games');
    await comeIntoView();
    expect(last().path).toBe('/api/part?resource=players&key=1&id=3&');
    await last().answer(read<List>('part-related'));
    expect([...page.querySelectorAll('.lines .open')].map((row) => row.textContent)).toEqual(['Lunar Harbor']);
    await draw(null);
    go('/r/players/1', { replace: true });
    page = await draw(<Screen path="/r/players/1" from={undefined} panel="Deck" />);
    await comeIntoView();
    await last().answer({ ...read<List>('part-related'), cards: undefined, next: 'more' });
    const steps = history.length;
    await press(page, 'Size');
    expect(last().path).toBe('/api/part?resource=players&key=1&id=3&sort=size');
    expect(here()).toBe('/r/players/1');
    expect(history.length).toBe(steps);
    expect(history.state).toMatchObject({ lists: { 3: { query: 'sort=size' } } });
  });
});

it('begins the pages anew when anything else changes', () => {
  expect(changed('q=a&after=x', { sort: '-name' })).toBe('q=a&sort=-name');
  expect(changed('q=a', { q: 'b & c', 'filter[plan]': 'pro' })).toBe('q=b+%26+c&filter[plan]=pro');
});
