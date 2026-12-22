import { readdirSync, readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { Frame } from '../src/Frame';
import type { Block, Panel, Screen } from '../src/protocol';
import { Drawn } from '../src/Screen';
import { draw } from './setup';

/** What the PHP tests wrote: both sides are held to the same files. */
const folder = new URL('../../tests/protocol/', `file://${import.meta.dirname}/`);
const example = <Answer,>(name: string): Answer => JSON.parse(readFileSync(new URL(`${name}.json`, folder), 'utf8')) as Answer;

const flat = (blocks: Block[]): Block[] => blocks.flatMap((block) => ('in' in block ? [block, ...flat(block.in)] : [block]));

window.matchMedia ??= (() => ({ matches: false, addEventListener() {}, removeEventListener() {} })) as unknown as typeof matchMedia;

describe('the examples PHP wrote', () => {
  for (const file of readdirSync(folder)) {
    const answer = example<Partial<Screen>>(file.replace('.json', ''));
    if (answer.blocks === undefined) continue;
    const screen = answer as Screen;
    it(`draws every block of ${file}`, async () => {
      const page = await draw(<Drawn screen={screen} panel="Deck" />);
      expect(page.querySelector('h1')?.textContent).toBe(screen.title);
      const text = page.textContent ?? '';
      for (const block of flat(screen.blocks)) {
        if ('id' in block && screen.form?.state.hidden.includes(block.id ?? '')) continue;
        if ('label' in block) expect(text).toContain(block.label);
        if ('title' in block && block.title !== undefined) expect(text).toContain(block.title);
        if (block.is === 'note') expect(text).toContain(block.text);
        if ('value' in block && block.value !== null && block.is !== 'image') expect(text).toContain(block.value.text);
        if ('value' in block && block.value === null) expect(text).toContain(block.placeholder ?? '—');
      }
      for (const field of page.querySelectorAll('input, select, textarea')) {
        expect((field as HTMLInputElement).labels?.length, `${field.id} is named`).toBe(1);
      }
    });
  }
});

describe('a row', () => {
  it('says in words what a mark, a picture and a hint say', async () => {
    const page = await draw(<Drawn screen={example<Screen>('row')} panel="Deck" />);
    expect(page.querySelector('.mark.ok')?.getAttribute('aria-hidden')).toBe('true');
    expect(page.querySelector('.mark.ok + .sr-only')?.textContent).toBe('Yes');
    expect(page.querySelector('img')?.alt).toBe('Picture');
    expect(page.querySelector('[data-tip="22 Dec 2026, 09:00"]')?.textContent).toBe('3 hours ago (22 Dec 2026, 09:00)');
    expect(page.querySelector('.badge')?.className).toBe('badge accent');
    expect(page.querySelector('details')?.open).toBe(false);
  });

  it('shows a value as text, whatever is in it', async () => {
    const blocks: Block[] = [{ is: 'text', name: 'a', label: 'A', value: { text: '<img src=x onerror=alert(1)>' } }];
    const page = await draw(<Drawn screen={{ title: 'T', blocks }} panel="Deck" />);
    expect(page.querySelector('img')).toBeNull();
    expect(page.textContent).toContain('<img src=x');
  });
});

describe('the frame', () => {
  it('marks where one is, a row\'s page included', async () => {
    const panel = example<Panel>('panel');
    const page = await draw(
      <Frame panel={panel} address="/r/players/3">
        content
      </Frame>,
    );
    expect([...page.querySelectorAll('nav a')].map((link) => link.textContent)).toEqual(panel.menu.map((item) => item.label));
    expect(page.querySelector('[aria-current]')?.textContent).toBe('Players');
  });
});
