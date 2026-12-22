import { act } from 'react';
import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { go, hold, leaving } from '../src/address';
import { turn } from '../src/form/markdown';
import type { Save } from '../src/protocol';
import { Screen } from '../src/Screen';
import { draw, type } from './setup';

const read = <Answer,>(name: string): Answer => JSON.parse(readFileSync(`${import.meta.dirname}/../../tests/protocol/${name}.json`, 'utf8')) as Answer;
let asked: { method: string; path: string; body: Save }[] = [];
let answers: Record<string, () => Response | Promise<Response>> = {};
const json = (what: unknown, status = 200) => () => new Response(JSON.stringify(what), { status });
const saved = () => asked.filter(({ method }) => method === 'PATCH');

beforeEach(() => {
  asked = [];
  history.replaceState({ i: 0 }, '', '/r/catalogue/3/edit');
  answers = { 'GET /api/r/catalogue/3/edit': json(read('form-inputs')), 'GET /api/options': json(read('options')), 'POST /api/preview': json(read('preview')), 'PATCH /api/r/catalogue/3': json({ message: 'Saved', to: '/r/catalogue/3' }) };
  vi.stubGlobal('fetch', async (address: string, { method = 'GET', body }: { method?: string; body?: string } = {}) => {
    const [path = ''] = address.split('?');
    asked.push({ method, path: address, body: body === undefined ? null : JSON.parse(body) });
    return (answers[`${method} ${path}`] ?? json({ error: { status: 404, message: 'Not here.' } }, 404))();
  });
});
afterEach(() => vi.unstubAllGlobals());

const soon = (time = 20) => act(async () => void (await new Promise((done) => setTimeout(done, time))));
const press = async (element: Element | null | undefined) => {
  if (!(element instanceof HTMLElement)) throw new Error('There is nothing to press.');
  await act(async () => element.click());
  await soon();
};
const button = (page: Element, name: string) => [...page.querySelectorAll('button')].find((one) => one.textContent?.trim().startsWith(name) || one.getAttribute('aria-label') === name);
const open = async () => {
  const page = await draw(<Screen path="/r/catalogue/3/edit" from={undefined} panel="Deck" />);
  await soon();
  return page;
};

describe('saving', () => {
  it('sends the whole form, says what was changed, and goes on', async () => {
    const page = await open();
    await type(page.querySelector('[name=title]'), 'Pixel Farm 2');
    await type(page.querySelector('[name="releases.0.version"]'), '1.1');
    await press(button(page, 'Save'));
    const [{ body } = { body: null }] = saved();
    expect(body?.changed).toEqual(['title', 'releases']);
    // What the form was opened with, untouched, so that nothing another person added is taken for removed.
    const { title, releases } = read<{ form: { values: Record<string, unknown> } }>('form-inputs').form.values;
    expect(body?.opened).toEqual({ title, releases });
    expect(body?.values).toMatchObject({ title: 'Pixel Farm 2', system: 'gba', cover: ['kept-1'], releases: [{ key: '4', values: { version: '1.1' } }] });
    expect(location.pathname).toBe('/r/catalogue/3');
  });

  it('is no change when a value is what it was again', async () => {
    const page = await open();
    await type(page.querySelector('[name=title]'), 'x');
    await type(page.querySelector('[name=title]'), 'Pixel Farm');
    await press(button(page, 'Save'));
    expect(saved()[0]?.body.changed).toEqual([]);
  });

  it('puts an error at its row, and it moves with the row', async () => {
    const page = await open();
    answers['PATCH /api/r/catalogue/3'] = json(read('form-errors'), 422);
    await press(button(page, 'Add release'));
    expect(document.activeElement?.getAttribute('name')).toBe('releases.1.version');
    await press(button(page, 'Save'));
    const wrong = () => [...page.querySelectorAll('[aria-invalid]')].map((one) => one.getAttribute('name'));
    expect(wrong()).toEqual(['title', 'releases.1.sha1']);
    expect(page.querySelector('.problem')?.textContent).toContain('Row 2: SHA-1 must be');
    await press(button(page, 'Remove row 1'));
    expect(wrong()).toEqual(['title', 'releases.0.sha1']);
  });

  it('tells of what someone else wrote in the same field, shows it, and lets the person decide', async () => {
    const page = await open();
    const field = page.querySelector<HTMLInputElement>('[name=title]');
    await type(field, 'Mine');
    answers['PATCH /api/r/catalogue/3'] = json({ error: { status: 409, message: 'Not saved.', fields: { title: ['Title was changed.'] }, now: { values: { title: 'Theirs' } } } }, 409);
    await press(button(page, 'Save'));
    expect(field?.value).toBe('Mine');
    expect(page.querySelector('.problem')?.textContent).toContain('Title was changed.');
    await press(button(page, 'Show theirs'));
    expect(field?.value).toBe('Theirs');
    await press(button(page, 'Show mine again'));
    expect(field?.value).toBe('Mine');
    answers['PATCH /api/r/catalogue/3'] = json({ message: 'Saved', to: '/r/catalogue/3' });
    await press(button(page, 'Save'));
    // It says what it is written over, and the server lets it through only when that is what is there.
    expect(saved().at(-1)?.body).toMatchObject({ values: { title: 'Mine' }, changed: ['title'], opened: { title: 'Theirs' } });
    expect(location.pathname).toBe('/r/catalogue/3');
  });

  it('writes nothing over what someone else wrote when that is to stand', async () => {
    const page = await open();
    await type(page.querySelector('[name=title]'), 'Mine');
    answers['PATCH /api/r/catalogue/3'] = json({ error: { status: 409, message: 'Not saved.', fields: { title: ['Title was changed.'] }, now: { values: { title: 'Theirs' } } } }, 409);
    await press(button(page, 'Save'));
    await press(button(page, 'Show theirs'));
    await press(button(page, 'Save'));
    expect(saved().at(-1)?.body.changed).toEqual([]);
  });

  it('keeps the least number of rows', async () => {
    const page = await open();
    await press(button(page, 'Remove row 1'));
    expect(page.querySelectorAll('[name^="releases.0."]')).toHaveLength(2);
  });

  it('is not done while a file did not arrive', async () => {
    const page = await open();
    const field = page.querySelector<HTMLInputElement>('input[type=file]');
    if (field === null) throw new Error('There is no field for a file.');
    const big = new File(['x'], 'big.gif', { type: 'image/gif' });
    Object.defineProperty(big, 'size', { value: 20_000_000 });
    Object.defineProperty(field, 'files', { value: [big] });
    await act(async () => void field.dispatchEvent(new Event('change', { bubbles: true })));
    expect(page.querySelector('.upload')?.textContent).toContain('at most 12 MB');
    await press(button(page, 'Save'));
    expect(saved()).toHaveLength(0);
    expect(page.querySelector('.problem')?.textContent).toContain('a file did not arrive');
    await press(button(page, 'Close the message'));
    await press(button(page, 'Save'));
    expect(saved()).toHaveLength(1);
  });

  it('asks for a dialog over a form, and then still for the form', async () => {
    const asks: string[] = [];
    const below = hold((leave) => (asks.push('form'), leave()));
    const above = hold((leave) => (asks.push('dialog'), leave()));
    leaving(() => asks.push('gone'));
    expect(asks).toEqual(['dialog', 'form', 'gone']);
    below();
    above();
  });

  it('holds the screen while something is not saved', async () => {
    const page = await open();
    await type(page.querySelector('[name=title]'), 'x');
    await act(async () => go('/r/players'));
    expect(location.pathname).toBe('/r/catalogue/3/edit');
    await press(button(page, 'Stay'));
    await act(async () => go('/r/players'));
    await press(button(page, 'Leave'));
    expect(location.pathname).toBe('/r/players');
  });
});

describe('fields', () => {
  it('finds on the server, and shows what was chosen by its name', async () => {
    const page = await open();
    const field = page.querySelector<HTMLInputElement>('[name=player_id]');
    expect(field?.value).toBe('Ada Nguyễn');
    await act(async () => field?.focus());
    await press(field);
    await type(field, 'love');
    await soon(250);
    expect(asked.at(-1)?.path).toContain('field=player_id&q=love');
    await press(page.querySelectorAll('[role=option]')[1]);
    expect(field?.value).toBe('Ada Lovelace');
    await press(button(page, 'Save'));
    expect(saved()[0]?.body.values.player_id).toBe('9');
  });

  it('chooses several', async () => {
    const page = await open();
    await press(page.querySelector('[name=tags]'));
    await press([...page.querySelectorAll('[role=option]')].find((one) => one.textContent === 'Race'));
    await press(button(page, 'Remove Farm'));
    await press(button(page, 'Save'));
    expect(saved()[0]?.body.values.tags).toEqual(['race']);
  });

  it('takes a file away, and back', async () => {
    const page = await open();
    await press(button(page, 'Remove pixel-farm.png'));
    expect(page.querySelector('.upload.empty')).not.toBeNull();
    await press(button(page, 'Keep pixel-farm.png after all'));
    await press(button(page, 'Save'));
    expect(saved()[0]?.body.changed).toEqual([]);
  });

  it('shows Markdown as the server made it', async () => {
    const page = await open();
    await press(button(page, 'Preview'));
    expect(page.querySelector('.prose strong')?.textContent).toBe('calm');
  });
});

describe('the buttons of Markdown', () => {
  const after = (what: Parameters<typeof turn>[0], all: string) => {
    const start = all.indexOf('[');
    const end = all.indexOf(']') - 1;
    const text = all.replace(/[[\]]/g, '');
    const edit = turn(what, text, start, end);
    const next = text.slice(0, edit.from) + edit.text + text.slice(edit.to);
    const [from, to] = edit.select;
    return `${next.slice(0, from)}[${next.slice(from, to)}]${next.slice(to)}`;
  };
  it.each([
    ['bold', 'a [calm] game', 'a **[calm]** game'],
    ['bold', 'a **[calm]** game', 'a [calm] game'],
    ['bold', 'a [calm ]game', 'a **[calm]** game'],
    ['italic', '[]', '_[words]_'],
    ['heading', 'one\ntw[]o', 'one\n## two[]'],
    ['bullets', '[one\ntwo]', '[- one\n- two]'],
    ['bullets', '[- one\n- two]', '[one\ntwo]'],
    ['numbers', '[- one\n- two\n]', '[1. one\n2. two]\n'],
    ['quote', 'x[y]', '> xy[]'],
  ] as const)('%s turns %j into %j', (what, before, then) => expect(after(what, before)).toBe(then));
  it('leaves what is still to be written of a link marked', () => {
    expect(turn('link', 'see here', 4, 8)).toEqual({ from: 4, to: 8, text: '[here](https://)', select: [11, 19] });
    expect(turn('link', 'https://a.b', 0, 11)).toEqual({ from: 0, to: 11, text: '[words](https://a.b)', select: [1, 6] });
  });
});
