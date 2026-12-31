import { readdirSync, readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { Frame, grouped } from '../src/Frame';
import type { Block, Panel, Screen } from '../src/protocol';
import { Drawn } from '../src/Screen';
import { draw } from './setup';

/** What the PHP tests wrote: both sides are held to the same files. */
const folder = new URL('../../tests/protocol/', `file://${import.meta.dirname}/`);
const example = <Answer,>(name: string): Answer => JSON.parse(readFileSync(new URL(`${name}.json`, folder), 'utf8')) as Answer;

const flat = (blocks: Block[]): Block[] => blocks.flatMap((block) => ('in' in block && block.is !== 'repeater' ? [block, ...flat(block.in)] : [block]));


describe('the examples PHP wrote', () => {
  for (const file of readdirSync(folder)) {
    const answer = example<Partial<Screen>>(file.replace('.json', ''));
    // The dialog of an action is drawn in its own test.
    if (answer.blocks === undefined || answer.actions === undefined) continue;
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
        if ('value' in block && block.value?.html !== undefined) expect(page.querySelector('.prose')?.innerHTML).toBe(block.value.html);
        else if ('value' in block && block.value !== null && block.is !== 'image') expect(text).toContain(block.value.text);
        if ('value' in block && block.value === null) expect(text).toContain(block.placeholder ?? '—');
      }
      for (const field of page.querySelectorAll('input, select, textarea')) {
        expect(field.hasAttribute('aria-label') || (field as HTMLInputElement).labels?.length === 1, `${field.outerHTML} is named`).toBe(true);
      }
    });
  }
});

describe('a row', () => {
  it('says in words what a mark, a picture and a hint say', async () => {
    const blocks: Block[] = [
      { is: 'icon', name: 'is_verified', label: 'Verified', value: { text: 'Yes', icon: 'tick-02', color: 'green' } },
      { is: 'image', name: 'avatar', label: 'Picture', value: { text: 'Picture', image: '/a.svg' } },
      { is: 'text', name: 'seen_at', label: 'Last seen', value: { text: '3 hours ago', tip: '22 Dec 2026, 09:00' } },
      { is: 'text', name: 'plan', label: 'Plan', value: { text: 'Pro', badge: 'amber' } },
    ];
    const page = await draw(<Drawn screen={{ title: 'T', actions: [], blocks }} panel="Deck" />);
    expect(page.querySelector('.toned.green .mark')?.getAttribute('aria-hidden')).toBe('true');
    expect(page.querySelector('.toned.green')?.textContent).toBe('Yes');
    expect(page.querySelector('img')?.alt).toBe('Picture');
    expect(page.querySelector('[data-tip="22 Dec 2026, 09:00"]')?.textContent).toBe('3 hours ago (22 Dec 2026, 09:00)');
    expect(page.querySelector('.badge')?.className).toBe('badge amber');
  });

  it('has its picture, a line and its marks around its name', async () => {
    const page = await draw(<Drawn path="/r/players/1" screen={example<Screen>('row')} panel="Deck" />);
    const hero = page.querySelector('.hero');
    expect(hero?.querySelector('h1')?.textContent).toBe('Ada Nguyễn');
    expect(hero?.querySelector('img')?.getAttribute('src')).toBe('/avatars/1.svg');
    expect(hero?.querySelector('.under-name')?.textContent).toContain('ada@example.com');
    expect([...(hero?.querySelectorAll('.hero-marks > span') ?? [])].map((mark) => mark.textContent)).toEqual(['Pro', 'Banned']);
    expect(page.querySelector('details')?.open).toBe(false);
  });

  it('shows a value as text, whatever is in it', async () => {
    const blocks: Block[] = [{ is: 'text', name: 'a', label: 'A', value: { text: '<img src=x onerror=alert(1)>' } }];
    const page = await draw(<Drawn screen={{ title: 'T', actions: [], blocks }} panel="Deck" />);
    expect(page.querySelector('img')).toBeNull();
    expect(page.textContent).toContain('<img src=x');
  });
});

describe('the frame', () => {
  it('marks where one is, a row\'s page included', async () => {
    const panel = example<Panel>('panel');
    const page = await draw(
      <Frame panel={panel} path="/r/players/3" leave={async () => {}}>
        content
      </Frame>,
    );
    expect([...page.querySelectorAll('.side nav a')].map((link) => link.querySelector('span')?.textContent)).toEqual(grouped(panel.menu).flatMap(({ items }) => items.map((item) => item.label)));
    expect(page.querySelector('.side [aria-current] span')?.textContent).toBe('Players');
  });
  it('puts the items of a group together, where its first one is', () => {
    const item = (label: string, group?: string) => ({ label, to: `/r/${label}`, ...(group === undefined ? {} : { group }) });
    const groups = grouped([item('home'), item('players', 'Library'), item('tickets', 'Help'), item('games', 'Library')]);
    expect(groups.map(({ group, items }) => [group, items.map(({ label }) => label)])).toEqual([
      [undefined, ['home']],
      ['Library', ['players', 'games']],
      ['Help', ['tickets']],
    ]);
  });
});
