import { act } from 'react';
import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { follow, go, here } from '../src/address';
import { forgetAnswers } from '../src/answer';
import { App } from '../src/App';
import { untellAll } from '../src/parts/told';
import type { List, Panel } from '../src/protocol';
import { begun, isOf } from '../src/session';
import { comeIntoView, draw, type } from './setup';

const read = <Kind,>(name: string): Kind => JSON.parse(readFileSync(`${import.meta.dirname}/../../tests/protocol/${name}.json`, 'utf8')) as Kind;
follow();

let asked: { method: string; path: string; body: unknown }[] = [];
let answers: Record<string, unknown> = {};
const list = read<List>('list');
const keys = list.rows.map(({ key }) => key);

const settle = (time = 10) => act(async () => void (await new Promise((done) => setTimeout(done, time))));
const press = async (element: Element | null | undefined) => {
  if (!(element instanceof HTMLElement)) throw new Error('There is nothing to press.');
  await act(async () => element.click());
  await settle();
};
const key = async (name: string, more: KeyboardEventInit = {}) => {
  await act(async () => void (document.activeElement ?? document.body).dispatchEvent(new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true, ...more })));
  await settle();
};
const named = (page: Element, name: string) => [...page.querySelectorAll('button, a')].find((one) => (one.getAttribute('aria-label') ?? one.textContent)?.trim() === name);
const open = async (address = '/r/players') => {
  go(address, { replace: true });
  const page = await draw(<App />);
  await settle();
  await settle();
  return page;
};

beforeEach(() => {
  asked = [];
  isOf(null);
  begun();
  untellAll();
  forgetAnswers();
  localStorage.clear();
  answers = {
    '/api/panel': read('panel'),
    '/api/r/players': list,
    '/api/counts/players': read('counts'),
    '/api/search': read('found'),
    '/api/r/players/1/edit': { ...read<object>('row'), title: 'Edit Ada', actions: [], blocks: [{ is: 'text-input', id: '0', name: 'name', label: 'Name' }], form: { resource: 'players', key: '1', button: 'Save changes', values: { name: 'Ada' }, state: { hidden: [], required: ['name'], options: {}, switches: {} } } },
  };
  vi.stubGlobal('fetch', async (address: string, { method = 'GET', body }: { method?: string; body?: string } = {}) => {
    const [path = ''] = address.split('?');
    asked.push({ method, path: decodeURIComponent(address), body: body === undefined ? null : JSON.parse(body) });
    if (path.startsWith('/api/export/')) return new Response('a,b');
    const answer = answers[path] ?? (/^\/api\/r\/players\/\d+$/.test(path) ? { ...read<object>('row'), title: `Player ${path.split('/').at(-1)}`, head: { one: 'Player', key: path.split('/').at(-1), title: `Player ${path.split('/').at(-1)}` }, blocks: [] } : undefined);
    return answer === undefined ? new Response(JSON.stringify({ error: { status: 404, message: 'Not here.' } }), { status: 404 }) : new Response(JSON.stringify(answer));
  });
});
afterEach(async () => {
  await draw(null);
  vi.unstubAllGlobals();
});

describe('a look at a row', () => {
  it('opens beside the list, which is not asked for again, and is in the address', async () => {
    const page = await open('/r/players?sort=name');
    const table = page.querySelector('table');
    await press(page.querySelectorAll('tbody a.open')[2]);
    expect(here()).toBe(`/r/players?sort=name&open=${keys[2]}`);
    expect(page.querySelector('.peek h2')?.textContent).toBe(`Player ${keys[2]}`);
    expect(page.querySelector('table')).toBe(table);
    expect(asked.filter(({ path }) => path.startsWith('/api/r/players?'))).toHaveLength(1);
    // The server is never asked for what only the interface knows.
    expect(asked.some(({ path }) => path.includes('open='))).toBe(false);
  });

  it('goes on to the next row and back by a key, and closes by Escape', async () => {
    const page = await open();
    const steps = history.length;
    await press(page.querySelectorAll('tbody a.open')[0]);
    await key('j');
    await key('j');
    expect(here()).toBe(`/r/players?open=${keys[2]}`);
    await key('k');
    expect(page.querySelector('.peek h2')?.textContent).toBe(`Player ${keys[1]}`);
    expect(history.length).toBe(steps + 1);
    expect(named(page, 'Previous player')?.getAttribute('aria-disabled')).toBe('false');
    await key('Escape');
    await settle(30);
    expect(page.querySelector('.peek')).toBeNull();
    expect(here()).toBe('/r/players');
    expect(document.activeElement?.id).toBe(`list-${keys[1]}`);
  });

  it('is there at once when its address is opened, and not where rows open their whole page', async () => {
    expect((await open(`/r/players?open=${keys[4]}`)).querySelector('.peek h2')?.textContent).toBe(`Player ${keys[4]}`);
    forgetAnswers();
    answers['/api/r/players'] = { ...list, whole: true };
    const page = await open(`/r/players?open=${keys[4]}`);
    await settle();
    expect(page.querySelector('.peek')).toBeNull();
    expect(here()).toBe(`/r/players/${keys[4]}`);
  });

  it('leaves a new tab to the browser', async () => {
    const page = await open();
    const link = page.querySelector<HTMLAnchorElement>('tbody a.open');
    expect(link?.getAttribute('href')).toBe(`/r/players/${keys[0]}`);
    const click = new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: true });
    link?.addEventListener('click', (event) => event.preventDefault(), { once: true });
    await act(async () => void link?.dispatchEvent(click));
    expect(here()).toBe('/r/players');
  });
});

describe('the views of a list', () => {
  const views = (page: Element) => [...page.querySelectorAll('.view')].map((view) => [view.textContent, view.getAttribute('aria-pressed')]);

  it('are those PHP says, with how many rows each has', async () => {
    const page = await open();
    expect(views(page)[0]).toEqual(['All players60', 'true']);
    await press(page.querySelectorAll('.view')[1]);
    expect(here()).toBe('/r/players?filter[plan]=plus,pro');
  });

  it('can be made of what is set, kept, and taken away', async () => {
    answers['/api/r/players'] = { ...list, filters: list.filters.map((filter) => ({ ...filter, value: null })) };
    let page = await open('/r/players?q=ada&sort=name');
    await press(named(page, 'Save view'));
    await press(page.querySelector('dialog .answers .main'));
    expect(page.querySelector('dialog [role=alert]')?.textContent).toContain('Write a name');
    await type(page.querySelector('#view-name'), 'Adas');
    await press(page.querySelector('dialog .answers .main'));
    expect(views(page).at(-1)).toEqual(['Adas', 'true']);
    page = await open('/r/players');
    expect(views(page).at(-1)).toEqual(['Adas', 'false']);
    await press(page.querySelectorAll('.view')[page.querySelectorAll('.view').length - 1]);
    expect(here()).toBe('/r/players?q=ada&sort=name');
    await press([...page.querySelectorAll('.views .choice')].find((one) => one.textContent === 'Delete view'));
    expect(views(page).some(([label]) => label === 'Adas')).toBe(false);
  });
});

describe('the search over everything', () => {
  it('finds rows and screens, and opens a row beside its list', async () => {
    const page = await open('/p/welcome');
    await key('k', { ctrlKey: true });
    await type(page.querySelector('.palette input'), 'ada');
    await settle(260);
    expect(asked.at(-1)?.path).toBe('/api/search?q=ada');
    expect(page.querySelector('.palette [aria-selected=true]')?.textContent).toContain('Ada Nguyễn');
    await key('Enter');
    expect(here()).toBe('/r/players?open=1');
    expect(page.querySelector('.palette')).toBeNull();
  });

  it('offers only what this person may do', async () => {
    const panel = read<Panel>('panel');
    const offered = async () => {
      const page = await open('/r/players');
      await key('k', { metaKey: true });
      return [...page.querySelectorAll('.palette [role=option]')].map((one) => one.textContent);
    };
    expect(await offered()).toContain('New player');
    answers['/api/panel'] = { ...panel, menu: panel.menu.filter(({ label }) => label === 'Players').map(({ new: _, ...item }) => item) };
    const less = await offered();
    expect(less).toContain('Players');
    expect(less).not.toContain('New player');
    expect(less).not.toContain('Games');
  });
});

describe('what can be taken away', () => {
  it('is offered to whoever may, and is what is chosen with the columns that are seen', async () => {
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:x', revokeObjectURL: () => {} }));
    HTMLAnchorElement.prototype.click = () => {};
    const page = await open('/r/players?filter[plan]=pro&sort=name');
    await press(page.querySelectorAll('tbody .tick')[1]);
    await press([...page.querySelectorAll('.chosen .button')].find((one) => one.textContent === 'Export'));
    const sent = asked.at(-1);
    expect(sent).toMatchObject({ method: 'POST', path: '/api/export/players', body: { sort: 'name', filter: { plan: 'pro' }, keys: [keys[1]] } });
    expect((sent?.body as { columns: string[] }).columns).not.toContain('open_tickets');
    const { export: _, ...none } = list;
    answers['/api/r/players'] = none;
    forgetAnswers();
    expect(named(await open(), 'Export')).toBeUndefined();
  });
});

describe('a form of a row', () => {
  it('says what saving it will change, saves by its key, and can begin anew', async () => {
    const page = await open('/r/players/1/edit');
    expect(page.querySelector('.crumbs')?.textContent).toBe('PlayersAda NguyễnEdit');
    expect(page.querySelector('.savebar .state')?.textContent).toBe('No changes');
    await type(page.querySelector('[name=name]'), 'Grace');
    expect(page.querySelector('.changes dd')?.textContent).toBe('Ada Grace');
    expect(page.querySelector('.savebar .state')?.textContent).toBe('1 unsaved change: name');
    await key('s', { ctrlKey: true });
    expect(asked.find(({ method }) => method === 'PATCH')).toMatchObject({ method: 'PATCH', path: '/api/r/players/1', body: { changed: ['name'], values: { name: 'Grace' } } });
  });

  it('asks before it is lost, also by a key', async () => {
    const page = await open('/r/players/1/edit');
    await type(page.querySelector('[name=name]'), 'Grace');
    await act(async () => go('/r/players'));
    await settle();
    expect(page.querySelector('dialog h2')?.textContent).toBe('Leave without saving?');
    await press(named(page, 'Stay'));
    expect(page.querySelector<HTMLInputElement>('[name=name]')?.value).toBe('Grace');
    await press(named(page, 'Discard'));
    await settle();
    expect(page.querySelector<HTMLInputElement>('[name=name]')?.value).toBe('Ada');
  });
});

describe('numbers with charts', () => {
  it('draw the one that is chosen', async () => {
    const stats = read<{ stats: { label: string }[] }>('overview-stats');
    answers['/api/p/overview'] = { title: 'Overview', actions: [], blocks: [{ is: 'stats', id: '0', title: '', wide: true }] };
    answers['/api/part'] = stats;
    const page = await open('/p/overview');
    await comeIntoView();
    await settle();
    const picks = [...page.querySelectorAll('.picks button')];
    expect(picks.map((one) => one.getAttribute('aria-pressed'))).toEqual(['true', 'false', 'false', 'false']);
    expect([...page.querySelectorAll('.legend button')].map((one) => one.textContent)).toEqual(['Plus', 'Pro']);
    await press(picks[1]);
    expect(page.querySelector('.drawn')?.getAttribute('aria-label')).toBe('New players');
    expect(page.querySelector('.plot .run')).not.toBeNull();
  });

  it('lead on from a rank, and read out a heat map by the arrow keys', async () => {
    answers['/api/p/overview'] = { title: 'Overview', actions: [], blocks: [{ is: 'chart', id: '1', title: 'Sessions' }] };
    answers['/api/part'] = read('overview-rank');
    let page = await open('/p/overview');
    await comeIntoView();
    await settle();
    expect(page.querySelector('.rank a')?.getAttribute('href')).toBe('/r/games?filter[system]=gba');
    answers['/api/part'] = read('overview-heat');
    forgetAnswers();
    page = await open('/p/overview');
    await comeIntoView();
    await settle();
    await act(async () => page.querySelector<HTMLElement>('.heat')?.focus());
    await key('ArrowRight');
    await key('ArrowDown');
    expect(page.querySelector('.heat [role=status]')?.textContent).toBe('Tuesday 00:00: 0 sessions');
  });
});
