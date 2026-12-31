import { act } from 'react';
import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { unfollowAll } from '../src/act/runs';
import { Corner } from '../src/act/Corner';
import { ListScreen } from '../src/list/ListScreen';
import { untellAll } from '../src/parts/told';
import type { ActNow, List } from '../src/protocol';
import { Screen } from '../src/Screen';
import { begun } from '../src/session';
import { draw, type } from './setup';

const read = <Answer,>(name: string): Answer => JSON.parse(readFileSync(`${import.meta.dirname}/../../tests/protocol/${name}.json`, 'utf8')) as Answer;

interface Asked {
  method: string;
  path: string;
  body: ActNow;
}
let asked: Asked[] = [];
let answers: Record<string, () => Response | Promise<Response>> = {};
const json = (what: unknown, status = 200) => () => new Response(JSON.stringify(what), { status });
const sent = () => asked.filter(({ method }) => method !== 'GET');

beforeEach(() => {
  history.replaceState(null, '', '/r/games');
  asked = [];
  answers = { 'GET /api/r/games': json(read('list-actions')), 'GET /api/r/players/1': json(read('screen-actions')), 'GET /api/act': json(read('act-form')) };
  vi.stubGlobal('fetch', async (address: string, { method = 'GET', body }: { method?: string; body?: string } = {}) => {
    const [path = ''] = address.split('?');
    asked.push({ method, path: address, body: body === undefined ? null : JSON.parse(body) });
    return (answers[`${method} ${path}`] ?? json({ error: { status: 404, message: 'Not here.' } }, 404))();
  });
});
afterEach(() => {
  act(() => {
    untellAll();
    unfollowAll();
  });
  vi.unstubAllGlobals();
  vi.useRealTimers();
});

const soon = () => act(async () => void (await new Promise((done) => setTimeout(done, 20))));
const press = async (element: Element | null | undefined) => {
  if (!(element instanceof HTMLElement)) throw new Error('There is nothing to press.');
  await act(async () => element.click());
  await soon();
};
const named = (page: Element, name: string) => [...page.querySelectorAll('button, a')].filter((one) => one.textContent?.trim().startsWith(name));

const list = async () => {
  const page = await draw(
    <>
      <ListScreen path="/r/games" label="Games" panel="Deck" />
      <Corner />
    </>,
  );
  await soon();
  return page;
};
const screen = async () => {
  const page = await draw(
    <>
      <Screen path="/r/players/1" from={undefined} panel="Deck" />
      <Corner />
    </>,
  );
  await soon();
  return page;
};

describe('the actions of rows', () => {
  it('are those of each row, a link where it leads and still where it is off', async () => {
    const page = await list();
    const [first, second] = [...page.querySelectorAll('tbody tr, .cards > li')];
    if (first === undefined || second === undefined) throw new Error('Two rows were sent.');
    expect(named(first, 'Edit')[0]?.getAttribute('href')).toBe('/r/games/7/edit');
    expect(named(first, 'Download')[0]?.getAttribute('target')).toBe('_blank');
    expect(named(first, 'Reply')).toHaveLength(1);
    expect(named(second, 'Reply')).toHaveLength(0);
    expect(named(second, 'Download')[0]?.tagName).toBe('BUTTON');
    expect(named(second, 'Download')[0]?.getAttribute('aria-disabled')).toBe('true');
  });

  it('ask for the row they stand in', async () => {
    const page = await list();
    await press(named(page, 'Reply')[0]);
    const question = new URLSearchParams(asked.at(-1)?.path.split('?')[1]);
    expect(Object.fromEntries(question)).toEqual({ resource: 'games', action: 'reply', at: 'row', key: '7' });
    expect(page.querySelector('dialog h2')?.textContent).toBe('Ban Ada Nguyễn?');
  });
});

describe('rows that are chosen', () => {
  const tick = (page: Element, name: string) => press(page.querySelector(`[aria-label="${name}"]`));

  it('are done together, after a yes, and those that failed stay chosen', async () => {
    const page = await list();
    expect(page.querySelector('.chosen')).toBeNull();
    await tick(page, 'Choose all on this page');
    expect(page.querySelector('.chosen')?.textContent).toContain('2 chosen');
    answers['POST /api/act'] = json(read('done-some'));
    await press(named(page.querySelector('.chosen') ?? page, 'Delete')[0]);
    expect(sent()).toHaveLength(0);
    const dialog = page.querySelector('dialog');
    expect(dialog?.textContent).toContain('Lunar Harbor, Pixel Farm');
    await press(dialog?.querySelector('.danger'));
    expect(sent()[0]?.body).toMatchObject({ resource: 'games', action: 'delete', at: 'bulk', keys: ['7', '8'] });
    expect(sent()[0]?.body.once).toMatch(/^[\w-]{16,}$/);
    expect(page.querySelector('dialog')).toBeNull();
    expect(page.querySelector('.chosen')?.textContent).toContain('1 chosen');
    expect(page.querySelector('[role=status].told')?.textContent).toContain('Pixel Farm Someone is playing it.');
  });

  it('shows how far an action is that goes on', async () => {
    const page = await list();
    await tick(page, 'Choose Pixel Farm');
    answers['POST /api/act'] = json(read('done-run'));
    answers['GET /api/runs/01hzy3m0c2d4e6f8a9b1c3d5e7'] = json(read('run'));
    await press(named(page, 'Find boxart')[0]);
    expect(page.querySelector('.runs progress')?.getAttribute('value')).toBe('31');
    expect(page.querySelector('.runs')?.textContent).toContain('No boxart was found.');
    const before = asked.filter(({ path }) => path.startsWith('/api/r/games')).length;
    answers['GET /api/runs/01hzy3m0c2d4e6f8a9b1c3d5e7'] = json({ ...read<object>('run'), done: 50, ended: true });
    await act(async () => void (await new Promise((done) => setTimeout(done, 800))));
    expect(page.querySelector('.runs')?.textContent).toContain('49 of 50 done, 1 failed');
    expect(asked.filter(({ path }) => path.startsWith('/api/r/games')).length).toBe(before + 1);
  });

  it('goes to the page before when its own has become empty', async () => {
    history.replaceState({ lists: { '': { trail: [{ after: '', rows: 25 }] } } }, '', '/r/games?after=x');
    answers['GET /api/r/games'] = json({ ...read<List>('list-actions'), rows: [] });
    await list();
    expect(location.search).toBe('');
  });
});

it('names its row, and offers nothing more once it is refused', async () => {
  const confirm = { title: 'Lock it?', button: 'Lock' };
  const games = read<List>('list-actions');
  answers['GET /api/r/games'] = json({ ...games, actions: [{ name: 'reply', label: 'Lock', confirm }] });
  answers['POST /api/act'] = json({ error: { status: 409, message: 'Something changed.' } }, 409);
  const page = await list();
  await press(named(page.querySelector('table, .cards') ?? page, 'Lock')[0]);
  const dialog = page.querySelector('dialog');
  expect(dialog?.textContent).toContain('Lunar Harbor');
  const before = asked.length;
  await press(dialog?.querySelector('.answers .main'));
  expect(dialog?.textContent).toContain('Something changed.');
  expect([...(dialog?.querySelectorAll('.answers button') ?? [])].map((one) => one.textContent)).toEqual(['OK']);
  expect(asked.slice(before).map(({ path }) => path.split('?')[0])).toEqual(['/api/act', '/api/r/games']);
});

describe('the main button of a page', () => {
  const mains = (page: Element) => [...page.querySelectorAll('.heading .button.main')].map((one) => one.textContent);
  const withActions = async (actions: unknown[]) => {
    answers['GET /api/r/players/1'] = json({ ...read<object>('screen-actions'), actions });
    return screen();
  };

  it('is the first that goes on with the row', async () => {
    expect(mains(await screen())).toEqual(['Edit']);
  });

  it('is never one with a colour, or one that only asks for a yes', async () => {
    const confirm = { title: 'Lock it?', button: 'Lock' };
    expect(mains(await withActions([{ name: 'ban', label: 'Ban', color: 'red' }, { name: 'lock', label: 'Lock', confirm }, { name: 'note', label: 'Note', color: 'gray' }]))).toEqual([]);
    expect(mains(await withActions([{ name: 'lock', label: 'Lock', confirm }, { name: 'reply', label: 'Reply', form: true, confirm }, { name: 'edit', label: 'Edit' }]))).toEqual(['Reply']);
  });

  it('is not put away in the menu', async () => {
    const red = ['a', 'b', 'c', 'd'].map((name) => ({ name, label: name, color: 'red' }));
    const page = await withActions([...red, { name: 'edit', label: 'Edit' }]);
    expect(mains(page)).toEqual(['Edit']);
    expect([...page.querySelectorAll('.heading .menu .choice')].map((one) => one.textContent)).toEqual(['c', 'd']);
  });

  it('is not there on a page that is about no row', async () => {
    answers['GET /api/p/growth'] = json({ title: 'Growth', blocks: [], actions: [{ name: 'refresh', label: 'Refresh' }] });
    const page = await draw(<Screen path="/p/growth" from={undefined} panel="Deck" />);
    await soon();
    expect(named(page, 'Refresh')).toHaveLength(1);
    expect(mains(page)).toEqual([]);
  });
});

describe('an action of a page', () => {
  it('sends its form once, however often it is pressed, and then everything is asked for again', async () => {
    const page = await screen();
    let answer = (_: Response) => {};
    answers['POST /api/act'] = () => new Promise((done) => (answer = done));
    await press(named(page, 'Ban')[0]);
    await type(page.querySelector('[name=reason]'), 'Sold copies.');
    const button = page.querySelector('dialog .answers .danger');
    await press(button);
    await press(button);
    expect(sent()).toHaveLength(1);
    expect(sent()[0]?.body).toMatchObject({ resource: 'players', action: 'ban', at: 'page', keys: ['1'], values: { reason: 'Sold copies.' } });
    expect(button?.getAttribute('aria-disabled')).toBe('true');
    await act(async () => answer(json(read('done'))()));
    await soon();
    expect(page.querySelector('dialog')).toBeNull();
    expect(page.querySelector('.told')?.textContent).toContain('Player banned');
    expect(asked.filter(({ path }) => path === '/api/r/players/1')).toHaveLength(2);
  });

  it('says what is wrong at the field and keeps what was written', async () => {
    const page = await screen();
    answers['POST /api/act'] = json({ error: { status: 422, message: 'One field needs another look.', fields: { reason: ['Reason is required.'] } } }, 422);
    await press(named(page, 'Ban')[0]);
    await type(page.querySelector('[name=reason]'), 'x');
    await press(page.querySelector('dialog .answers .danger'));
    const field = page.querySelector<HTMLTextAreaElement>('[name=reason]');
    expect(field?.value).toBe('x');
    expect(field?.getAttribute('aria-invalid')).toBe('true');
    expect(document.getElementById(field?.getAttribute('aria-describedby')?.split(' ')[0] ?? '')?.textContent).toBe('Reason is required.');
    expect(page.querySelector('.problem')?.textContent).toContain('One field needs another look.');
    await type(field, 'xy');
    expect(field?.getAttribute('aria-invalid')).toBeNull();
    expect(page.querySelector('.problem')).toBeNull();
  });

  it('asks before what was written is lost, and not when nothing was', async () => {
    const page = await screen();
    await press(named(page, 'Ban')[0]);
    await press(page.querySelector('dialog [aria-label=Close]'));
    expect(page.querySelector('dialog')).toBeNull();
    await press(named(page, 'Ban')[0]);
    await type(page.querySelector('[name=reason]'), 'Much to say');
    await press(page.querySelector('dialog [aria-label=Close]'));
    expect(page.querySelectorAll('dialog')).toHaveLength(2);
    await press(named(page, 'Stay')[0]);
    expect(page.querySelector<HTMLTextAreaElement>('[name=reason]')?.value).toBe('Much to say');
    await press(page.querySelector('dialog [aria-label=Close]'));
    await press(named(page, 'Leave')[0]);
    expect(page.querySelector('dialog')).toBeNull();
  });

  it('lets go of the page while its session is over, and goes on after it', async () => {
    const page = await screen();
    await press(named(page, 'Ban')[0]);
    await type(page.querySelector('[name=reason]'), 'Kept');
    answers['POST /api/act'] = json({ error: { status: 401, message: 'Sign in.' } }, 401);
    await press(page.querySelector('dialog .answers .danger'));
    expect(page.querySelector('dialog')?.hasAttribute('open')).toBe(false);
    answers['POST /api/act'] = json({ message: 'Player banned' });
    await act(async () => begun());
    await soon();
    expect(sent().at(-1)?.body.values).toEqual({ reason: 'Kept' });
    expect(page.querySelector('.told')?.textContent).toContain('Player banned');
  });

  it('sends the same once again when nothing answers', async () => {
    const page = await screen();
    let tries = 0;
    answers['POST /api/act'] = () => {
      if (++tries === 1) throw new TypeError('gone');
      return json({ message: 'Counted' })();
    };
    await press(named(page, 'Count again')[0]);
    await act(async () => void (await new Promise((done) => setTimeout(done, 900))));
    expect(sent()).toHaveLength(2);
    expect(sent()[0]?.body.once).toBe(sent()[1]?.body.once);
    expect(page.querySelector('.told')?.textContent).toContain('Counted');
  });
});
