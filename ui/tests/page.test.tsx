import { act } from 'react';
import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { go, here } from '../src/address';
import { forgetAnswers } from '../src/answer';
import type { Chart, List, Screen as Answer, Stats } from '../src/protocol';
import { Screen } from '../src/Screen';
import { comeIntoView, draw, type } from './setup';

const read = <Kind,>(name: string): Kind => JSON.parse(readFileSync(`${import.meta.dirname}/../../tests/protocol/${name}.json`, 'utf8')) as Kind;

let asked: { path: string; isQuiet: boolean; body: unknown; answer: (body: unknown, status?: number) => Promise<void> }[] = [];
const last = () => asked.at(-1) ?? expect.fail('Nothing was asked.');
const of = (id: string) => asked.filter(({ path }) => new URLSearchParams(path.split('?')[1]).get('id') === id);
const wait = (time: number) => act(async () => void (await vi.advanceTimersByTimeAsync(time)));
const hide = (isHidden: boolean) =>
  act(async () => {
    Object.defineProperty(document, 'hidden', { configurable: true, value: isHidden });
    document.dispatchEvent(new Event('visibilitychange'));
  });
const press = (element: Element | null | undefined) => act(async () => (element as HTMLElement).click());

beforeEach(() => {
  vi.useFakeTimers();
  forgetAnswers();
  localStorage.clear();
  asked = [];
  vi.stubGlobal(
    'fetch',
    (path: string, { signal, headers, body }: { signal?: AbortSignal; headers: Record<string, string>; body?: string }) =>
      new Promise<Response>((resolve, reject) => {
        signal?.addEventListener('abort', () => reject(new Error('Aborted.')));
        asked.push({
          path: decodeURIComponent(path),
          isQuiet: headers['Deck-Again'] === '1',
          body: body === undefined ? undefined : JSON.parse(body),
          answer: async (answer, status = 200) => {
            await act(async () => {
              resolve(new Response(JSON.stringify(answer), { status }));
              await vi.advanceTimersByTimeAsync(0);
            });
          },
        });
      }),
  );
});
afterEach(async () => {
  await draw(null);
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

const screen = (blocks: Answer['blocks'], change: Partial<Answer> = {}): Answer => ({ title: 'Growth', actions: [], blocks, ...change });
async function open(address: string, answer: Answer) {
  go(address, { replace: true });
  const page = await draw(<Screen path="/p/growth" from={undefined} panel="Deck" />);
  await last().answer(answer);
  return page;
}

describe('a page of parts', () => {
  it('asks for each part as it comes near, with what the page is narrowed by', async () => {
    const answer = read<Answer>('page-parts');
    const page = await open('/p/growth?filter[window]=7&utm=x', answer);
    expect(asked.map(({ path }) => path)).toEqual(['/api/p/growth?filter[window]=7']);
    expect([...page.querySelectorAll('h2')].map((head) => head.textContent)).toContain('Money');
    await comeIntoView();
    expect(of('0')[0]?.path).toBe('/api/part?page=growth&on[window]=7&id=0');
    expect(new Set(asked.slice(1).map(({ path }) => new URLSearchParams(path.split('?')[1]).get('id'))).size).toBe(asked.length - 1);
  });

  it('puts a filter in the address, asks for all anew, and keeps the old numbers until then', async () => {
    const page = await open('/p/growth', screen([{ is: 'stats', id: '0', title: 'Money' }], { filters: read<Answer>('page-parts').filters ?? [] }));
    await comeIntoView();
    await last().answer(read<Stats>('stats'));
    // One that always has a value has no "any" and no cross.
    expect([...page.querySelectorAll('.narrowed button, .narrows button')].map((one) => one.textContent)).not.toContain('Clear');
    expect(page.querySelector('[aria-label="Remove the filter Window"]')).toBeNull();
    await press([...page.querySelectorAll('[aria-label="What this page shows"] .segments button')].find((one) => one.textContent === '7 days'));
    expect(here()).toBe('/p/growth?filter[window]=7');
    expect(of('0').at(-1)?.path).toBe('/api/part?page=growth&on[window]=7&id=0');
    expect(page.textContent).toContain('USD 1,204.50');
    expect(page.querySelector('.old')).not.toBeNull();
  });

  it('says of one part alone that it could not be had, and asks for it again', async () => {
    const page = await open('/p/growth', screen([{ is: 'stats', id: '0', title: 'Money' }, { is: 'chart', id: '1', title: 'MRR' }]));
    await comeIntoView();
    await of('0')[0]?.answer(read<Stats>('stats'));
    await of('1')[0]?.answer({ error: { status: 500, message: 'Broken.' } }, 500);
    expect(page.textContent).toContain('USD 1,204.50');
    expect(page.querySelectorAll('[role=alert]')).toHaveLength(1);
    await press(page.querySelector('[role=alert] button'));
    await of('1')[1]?.answer(read<Chart>('chart-line'));
    expect(page.querySelector('.plot svg')).not.toBeNull();
    expect(page.querySelector('[role=alert]')).toBeNull();
  });

  it('sends an action of the page with what the page is narrowed by', async () => {
    const page = await open('/p/growth?filter[window]=7', screen([], { actions: [{ name: 'refresh', label: 'Refresh' }] }));
    await press([...page.querySelectorAll('button')].find((button) => button.textContent === 'Refresh'));
    expect(last().body).toMatchObject({ page: 'growth', on: { window: '7' }, action: 'refresh', at: 'page', keys: [] });
  });

  it('draws numbers that have no title without a head', async () => {
    const page = await open('/p/growth', screen([{ is: 'stats', id: '0', title: '' }]));
    await comeIntoView();
    await last().answer({ ...read<Stats>('stats'), title: '', text: undefined });
    expect(page.querySelector('h2')).toBeNull();
    expect(page.querySelectorAll('.figures li').length).toBeGreaterThan(0);
  });
});

describe('a part that is asked for every so many seconds', () => {
  const start = async () => {
    const page = await open('/p/growth', screen([{ is: 'stats', id: '0', title: 'Money', every: 60 }]));
    await comeIntoView();
    await last().answer(read<Stats>('stats'));
    return page;
  };

  it('comes again without a sign of it, and does not keep its person signed in', async () => {
    const page = await start();
    await wait(59_000);
    expect(of('0')).toHaveLength(1);
    await wait(1100);
    expect(of('0')).toHaveLength(2);
    expect(of('0').map(({ isQuiet }) => isQuiet)).toEqual([false, true]);
    expect(page.querySelector('.busy, .old, [aria-busy=true]')).toBeNull();
    await last().answer({ ...read<Stats>('stats'), stats: [{ label: 'MRR', value: 'USD 9' }] });
    expect(page.textContent).toContain('USD 9');
    await wait(60_100);
    expect(of('0')).toHaveLength(3);
  });

  it('waits while the tab is hidden, and then comes at once', async () => {
    await start();
    await hide(true);
    await wait(600_000);
    expect(of('0')).toHaveLength(1);
    await hide(false);
    await wait(10);
    expect(of('0')).toHaveLength(2);
  });

  it('keeps what is there when it fails, says so, and goes on trying', async () => {
    const page = await start();
    await wait(60_100);
    await last().answer({ error: { status: 503, message: 'Busy.' } }, 503);
    expect(page.textContent).toContain('USD 1,204.50');
    expect(page.querySelector('[role=alert]')).toBeNull();
    expect(page.querySelector('.stale')?.textContent).toContain('Not up to date. Busy.');
    await wait(60_100);
    await last().answer(read<Stats>('stats'));
    expect(page.querySelector('.stale')?.textContent).toBe('');
  });
});

describe('a chart', () => {
  const start = async (chart: Chart) => {
    const page = await open('/p/growth', screen([{ is: 'chart', id: '1', title: 'New and lost' }]));
    await comeIntoView();
    await last().answer(chart);
    return page;
  };
  const key = (page: Element, name: string) => act(async () => void page.querySelector('.plot')?.dispatchEvent(new KeyboardEvent('keydown', { key: name, bubbles: true })));

  it('is read out by the arrow keys', async () => {
    const chart = read<Chart>('chart-bars');
    const page = await start(chart);
    await key(page, 'End');
    expect(page.querySelector('.plot [role=status]')?.textContent).toBe('Week 51: New 15, Lost -6, in all 9');
    await key(page, 'ArrowLeft');
    expect(page.querySelector('.plot [role=status]')?.textContent).toContain('Week 50');
    await key(page, 'Escape');
    expect(page.querySelector('.values')).toBeNull();
  });

  it('hides a series, and never all of them', async () => {
    const page = await start(read<Chart>('chart-bars'));
    const [first, second] = page.querySelectorAll('.legend button');
    await press(first);
    expect([first, second].map((button) => button?.getAttribute('aria-pressed'))).toEqual(['false', 'true']);
    await press(second);
    expect([first, second].map((button) => button?.getAttribute('aria-pressed'))).toEqual(['true', 'true']);
  });

  it('can be read as a table', async () => {
    const chart = read<Chart>('chart-bars');
    const page = await start(chart);
    await press(page.querySelector('[aria-label="New and lost as a table"]'));
    expect([...page.querySelectorAll('.numbers tbody tr')].map((row) => [...row.children].map((cell) => cell.textContent))).toEqual(chart.labels.map((label, at) => [label, ...chart.series.map(({ shown }) => shown[at] ?? '—')]));
  });

  it('has a filter of its own, which is not in the address', async () => {
    const page = await start(read<Chart>('chart-bars'));
    await press([...page.querySelectorAll('.filled .segments button, .filled .choice input')].find((one) => one.textContent?.includes('14') || (one as HTMLInputElement).name === 'filter-days'));
    expect(last().path).toBe('/api/part?page=growth&id=1&filter[days]=14');
    expect(here()).toBe('/p/growth');
  });

  it('says that there is nothing', async () => {
    const chart = read<Chart>('chart-empty');
    const page = await start(chart);
    expect(page.querySelector('.plot')).toBeNull();
    expect(page.textContent).toContain(chart.empty ?? 'Nothing to show yet');
  });
});

describe('a filter that searches', () => {
  it('asks the server for what there is, and names what is chosen', async () => {
    const page = await open('/p/growth?filter[window]=7', screen([{ is: 'related', id: '3', title: 'Rooms' }]));
    await comeIntoView();
    await last().answer(read<List>('list-searching'));
    expect(page.textContent).toContain('Hostada (ada@example.com)');
    const box = page.querySelectorAll('.finds')[1];
    await act(async () => void box?.dispatchEvent(Object.assign(new Event('toggle'), { newState: 'open' })));
    await wait(10);
    expect(last().path).toBe('/api/options?page=growth&part=3&on[window]=7&filter=winner.username&q=');
    await type(box?.querySelector('input') ?? null, 'bo');
    await wait(200);
    expect(last().path).toContain('q=bo');
    await last().answer({ options: [{ value: '9', label: 'bo' }] });
    await press(box?.querySelector('[role=option]'));
    expect(last().path).toContain('&filter[winner.username]=9');
  });
});
