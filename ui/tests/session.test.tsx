import { act } from 'react';
import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { go, here } from '../src/address';
import { App, wanted } from '../src/App';
import { send, upload } from '../src/api';
import { told, untellAll } from '../src/parts/told';
import { begun, isOf } from '../src/session';
import type { Panel } from '../src/protocol';
import { draw, type } from './setup';

const read = (name: string): unknown => JSON.parse(readFileSync(`${import.meta.dirname}/../../tests/protocol/${name}.json`, 'utf8'));
const panel = read('panel') as Panel;

/** A server with one person, who may be signed in or not. */
let isIn = false;
let asked: string[] = [];
let who = panel.person;
let whose: (string | undefined)[] = [];

const settle = () => act(async () => void (await new Promise((done) => setTimeout(done, 5))));

beforeEach(() => {
  isIn = false;
  asked = [];
  whose = [];
  who = panel.person;
  isOf(null);
  untellAll();
  begun();
  vi.stubGlobal('fetch', async (path: string, { method, body, headers = {} }: { method: string; body?: string; headers?: Record<string, string> }) => {
    whose.push(headers['Deck-Person']);
    asked.push(`${method} ${decodeURIComponent(path)}`);
    const said = (status: number, answer: unknown) => new Response(status === 204 ? null : JSON.stringify(answer), { status });
    if (path === '/api/session') {
      if (method === 'DELETE') {
        isIn = false;
        return said(204, null);
      }
      if ((JSON.parse(body ?? '') as { password: string }).password !== 'password') return said(422, { error: { status: 422, message: 'Wrong name or password.' } });
      isIn = true;
      return said(200, { ...panel, person: who });
    }
    if (!isIn) return said(401, { error: { status: 401, message: 'Sign in.' } });
    if (path === '/api/panel') return said(200, { ...panel, person: who });
    return said(200, path.startsWith('/api/r/players?') ? read('list') : read('row'));
  });
});
afterEach(() => vi.unstubAllGlobals());

async function signIn(page: Element, password = 'password') {
  await type(page.querySelector('[name=name]'), 'admin');
  await type(page.querySelector('[name=password]'), password);
  await act(async () => page.querySelector<HTMLElement>('form.card .main')?.click());
  await settle();
}

it('sends whoever is not signed in to the door, and then where they wanted to go', async () => {
  go('/r/players?q=ada', { replace: true });
  const page = await draw(<App />);
  await settle();
  expect(here()).toBe('/sign-in?to=%2Fr%2Fplayers%3Fq%3Dada');
  await signIn(page, 'wrong');
  expect(page.querySelector('[role=alert]')?.textContent).toBe('Wrong name or password.');
  expect(document.activeElement?.getAttribute('name')).toBe('password');
  await signIn(page);
  expect(here()).toBe('/r/players?q=ada');
  expect(page.querySelector('tbody')).not.toBeNull();
  expect(page.querySelector('[name=password]')).toBeNull();
});

it('keeps what was open when a session ends, and asks again what was refused', async () => {
  isIn = true;
  go('/r/players', { replace: true });
  const page = await draw(<App />);
  await settle();
  const field = page.querySelector('.search input');
  isIn = false;
  await type(field, 'ada');
  await act(async () => void (await new Promise((done) => setTimeout(done, 300))));
  expect(page.querySelector('[name=password]')).not.toBeNull();
  expect(field?.closest('[hidden]')).not.toBeNull();
  await signIn(page);
  expect(page.querySelector('.search input')).toBe(field);
  expect(here()).toBe('/r/players?q=ada');
  expect(asked.at(-1)).toBe('GET /api/r/players?q=ada');
});

it('shows another person nothing of the one before, be it one of the same name', async () => {
  isIn = true;
  go('/r/players', { replace: true });
  const page = await draw(<App />);
  await settle();
  const table = page.querySelector('table');
  isIn = false;
  await act(async () => page.querySelector<HTMLElement>('th button')?.click());
  await settle();
  who = { ...panel.person, id: 'somebody else' };
  await signIn(page);
  expect(table?.isConnected).toBe(false);
});

const ban = { resource: 'players', action: 'ban', at: 'row', keys: ['7'], once: 'a-press-of-the-button' } as const;
const posts = () => asked.filter((one) => one === 'POST /api/act').length;

it('goes on with what someone began once they have signed in again', async () => {
  isIn = true;
  go('/r/players', { replace: true });
  const page = await draw(<App />);
  await settle();
  isIn = false;
  const doing = send('/act', 'POST', { ...ban, keys: ['7'] });
  await settle();
  await signIn(page);
  await expect(doing).resolves.toBeDefined();
  expect(posts()).toBe(2);
  expect(whose.at(-1)).toBe(panel.person.id);
});

it('does not do what one person began in the name of the next, and says so', async () => {
  isIn = true;
  go('/r/players', { replace: true });
  const page = await draw(<App />);
  await settle();
  isIn = false;
  const doing = send('/act', 'POST', { ...ban, keys: ['7'] }).catch((failure: unknown) => failure);
  await settle();
  who = { ...panel.person, id: 'somebody else' };
  await signIn(page);
  expect(await doing).toMatchObject({ status: 409 });
  expect(posts()).toBe(1);
  expect(told.snapshot().map(({ text }) => text)).toEqual(['Something was not done: whoever had begun it is signed out.']);
});

it('does not send again for the next person what got no answer', async () => {
  isIn = true;
  go('/r/players', { replace: true });
  const page = await draw(<App />);
  await settle();
  const server = fetch;
  vi.stubGlobal('fetch', async (path: string, options: RequestInit) => {
    if (path !== '/api/act') return server(path, options);
    asked.push('POST /api/act');
    throw new TypeError('Lost.');
  });
  const doing = send('/act', 'POST', { ...ban, keys: ['7'] }).catch((failure: unknown) => failure);
  await settle();
  // Before it is sent once more, they sign out and someone else signs in.
  await act(async () => [...page.querySelectorAll<HTMLElement>('button')].find((button) => button.textContent === 'Sign out')?.click());
  await settle();
  who = { ...panel.person, id: 'somebody else' };
  await signIn(page);
  expect(await doing).toMatchObject({ status: 409 });
  expect(posts()).toBe(1);
});

it('does not send a file again for the next person', async () => {
  const sent: string[] = [];
  vi.stubGlobal(
    'XMLHttpRequest',
    class {
      upload = {};
      status = 401;
      response = null;
      onload = () => {};
      onloadend = () => {};
      open() {}
      setRequestHeader(name: string, value: string) {
        if (name === 'Deck-Person') sent.push(value);
      }
      send() {
        this.onload();
        this.onloadend();
      }
    },
  );
  isOf('one');
  const sending = upload('/files', new FormData(), { signal: new AbortController().signal, progress: () => {} }).catch((failure: unknown) => failure);
  await settle();
  isOf('other');
  begun();
  expect(await sending).toMatchObject({ status: 409 });
  expect(sent).toEqual(['one']);
});

it('signs out', async () => {
  isIn = true;
  go('/r/players', { replace: true });
  const page = await draw(<App />);
  await settle();
  await act(async () => [...page.querySelectorAll<HTMLElement>('button')].find((button) => button.textContent === 'Sign out')?.click());
  await settle();
  expect(asked).toContain('DELETE /api/session');
  expect(here()).toBe('/sign-in');
  expect(page.querySelector('nav')).toBeNull();
});

it('goes after signing in only to a screen of the panel', () => {
  const to = (address: string) => wanted(`?to=${encodeURIComponent(address)}`);
  expect(to('/r/players?filter[plan]=pro')).toBe('/r/players?filter[plan]=pro');
  expect(to('/p/welcome')).toBe('/p/welcome');
  for (const bad of ['https://evil.example', '//evil.example', '/\\evil.example', '/sign-in', '/r/../../elsewhere', 'javascript:alert(1)']) expect(to(bad)).toBe('/');
});
