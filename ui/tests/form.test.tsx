import { act } from 'react';
import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import type { Change, Changed, Screen } from '../src/protocol';
import { Drawn } from '../src/Screen';
import { draw, type } from './setup';

const read = <Answer,>(name: string): Answer =>
  JSON.parse(readFileSync(`${import.meta.dirname}/../../tests/protocol/${name}.json`, 'utf8')) as Answer;
const answer = read<Changed>('changed');
let asked: Change[] = [];

beforeEach(() => {
  vi.useFakeTimers();
  asked = [];
  vi.stubGlobal('fetch', async (_: string, options: { body: string }) => {
    const change = JSON.parse(options.body) as Change;
    asked.push(change);
    return new Response(JSON.stringify({ ...answer, turn: change.turn }));
  });
});
afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

const wait = (time: number) => act(async () => void (await vi.advanceTimersByTimeAsync(time)));

it('draws what the server set, showed, required and offered', async () => {
  const page = await draw(<Drawn screen={read<Screen>('form')} panel="Deck" />);
  const field = <Kind extends HTMLElement>(name: string) => page.querySelector<Kind>(`[name="${name}"]`);
  expect(field('section')).toBeNull();
  expect(field('title')?.getAttribute('aria-required')).toBe('true');
  await type(field('title'), 'Hello, World');
  await wait(250);
  expect(asked[0]?.changed).toEqual(['title']);
  expect(field<HTMLInputElement>('slug')?.value).toBe('hello-world');
  expect([...(field<HTMLSelectElement>('section')?.options ?? [])].map((option) => option.value)).toEqual(['', 'tournament', 'stream', 'meeting']);
  expect(field('summary')?.getAttribute('aria-required')).toBe('true');
});

it('shows the date the moment the switch is on', async () => {
  const page = await draw(<Drawn screen={read<Screen>('form')} panel="Deck" />);
  expect(page.querySelector('[name="published_at"]')).toBeNull();
  await act(async () => page.querySelector<HTMLInputElement>('[name="is_published"]')?.click());
  expect(asked).toHaveLength(0);
  expect(page.querySelector('[name="published_at"]')?.getAttribute('aria-required')).toBe('true');
});

it('keeps the cursor where it was when the server writes in the field', async () => {
  const page = await draw(<Drawn screen={read<Screen>('form')} panel="Deck" />);
  const slug = page.querySelector<HTMLInputElement>('[name="slug"]');
  await type(page.querySelector('[name="title"]'), 'Hello');
  slug?.focus();
  await type(slug, 'Hello-wo');
  await type(page.querySelector('[name="title"]'), 'Hello, W');
  slug?.setSelectionRange(3, 3);
  await wait(250);
  expect(slug?.value).toBe('hello-world');
  expect(slug?.selectionStart).toBe(3);
});
