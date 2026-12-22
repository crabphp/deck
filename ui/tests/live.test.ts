import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../src/api';
import { LiveForm } from '../src/form/live';
import type { Change, Changed, FieldValue, FormState } from '../src/protocol';

const state = (change: Partial<FormState> = {}): FormState => ({ hidden: ['date'], required: ['title'], options: {}, switches: {}, ...change });

/** A server in the test's hands: each question waits until it is answered. */
function server() {
  const asked: { change: Change; signal: AbortSignal; answer: (set: Record<string, FieldValue>, state?: FormState) => Promise<void>; fail: (error: Error) => Promise<void> }[] = [];
  const send = (change: Change, signal: AbortSignal) =>
    new Promise<Changed>((resolve, reject) => {
      asked.push({
        change: structuredClone(change),
        signal,
        answer: async (set, next = state()) => {
          resolve({ turn: change.turn, set, state: next });
          await vi.advanceTimersByTimeAsync(0);
        },
        fail: async (error) => {
          reject(error);
          await vi.advanceTimersByTimeAsync(0);
        },
      });
    });
  return { asked, send, at: (index: number) => asked[index] ?? expect.fail(`Question ${index} was not asked.`) };
}

function open(live: string[] = ['title', 'kind', 'is_published'], start = state()) {
  const php = server();
  const values = { title: '', slug: '', kind: '', section: '', is_published: false };
  const form = new LiveForm({ resource: 'news', values, button: 'Save', state: start }, new Set(live), php.send);
  const type = (name: string, text: string) => form.change(name, text, true);
  return { form, php, type, values: () => form.snapshot().values };
}

beforeEach(() => void vi.useFakeTimers());
afterEach(() => void vi.useRealTimers());

describe('typing', () => {
  it('asks once for a word, after a pause, with the whole form', async () => {
    const { php, type } = open();
    for (const text of ['H', 'He', 'Hel', 'Hell', 'Hello']) {
      type('title', text);
      await vi.advanceTimersByTimeAsync(80);
    }
    expect(php.asked).toHaveLength(0);
    await vi.advanceTimersByTimeAsync(250);
    expect(php.asked).toHaveLength(1);
    expect(php.at(0).change).toMatchObject({ resource: 'news', turn: 1, changed: ['title'], byHand: ['title'], values: { title: 'Hello', section: '' } });
  });

  it('asks nothing for a field that is not live', async () => {
    const { php, type } = open();
    type('slug', 'mine');
    await vi.advanceTimersByTimeAsync(5000);
    expect(php.asked).toHaveLength(0);
  });

  it('drops an answer when the field has changed since, and uses the next', async () => {
    const { php, type, values } = open();
    type('title', 'One');
    await vi.advanceTimersByTimeAsync(250);
    type('title', 'One two');
    await php.at(0).answer({ slug: 'one', title: 'ONE' });
    expect(values()).toMatchObject({ title: 'One two', slug: '' });
    await vi.advanceTimersByTimeAsync(250);
    await php.at(1).answer({ slug: 'one-two' });
    expect(values()).toMatchObject({ title: 'One two', slug: 'one-two' });
  });

  it('keeps the last answer when an older one comes after it', async () => {
    const { php, type, values } = open();
    type('title', 'One');
    await vi.advanceTimersByTimeAsync(250);
    type('title', 'Two');
    await vi.advanceTimersByTimeAsync(250);
    expect(php.at(0).signal.aborted).toBe(true);
    await php.at(1).answer({ slug: 'two' });
    await php.at(0).answer({ slug: 'one' });
    expect(values().slug).toBe('two');
  });

  it('does not write over what the person wrote while the answer was on its way', async () => {
    const { form, php, type, values } = open();
    type('title', 'One');
    await vi.advanceTimersByTimeAsync(250);
    type('slug', 'my own');
    await php.at(0).answer({ slug: 'one' });
    expect(values().slug).toBe('my own');
    type('title', 'One two');
    await vi.advanceTimersByTimeAsync(250);
    expect(php.at(1).change.byHand).toEqual(['title', 'slug']);
    expect(form.snapshot().written).toEqual({});
  });

  it('takes a field the server wrote as no longer the person\'s', async () => {
    const { form, php, type } = open();
    type('slug', 'mine');
    type('title', 'One');
    await vi.advanceTimersByTimeAsync(250);
    await php.at(0).answer({ slug: 'one' });
    expect(form.snapshot().written).toEqual({ slug: 1 });
    type('title', 'Two');
    await vi.advanceTimersByTimeAsync(250);
    expect(php.at(1).change.byHand).toEqual(['title']);
  });
});

describe('choosing', () => {
  it('asks at once', async () => {
    const { form, php } = open();
    form.change('kind', 'event');
    await vi.advanceTimersByTimeAsync(0);
    expect(php.at(0).change.changed).toEqual(['kind']);
  });

  it('empties a choice that was made from the old options meanwhile', async () => {
    const { form, php, values } = open();
    form.change('kind', 'event');
    await vi.advanceTimersByTimeAsync(0);
    form.change('section', 'client');
    await php.at(0).answer({}, state({ options: { section: [{ value: 'stream', label: 'Streams' }] } }));
    expect(values().section).toBe('');
  });

  it('keeps a choice when the kind is changed and changed back', async () => {
    const { form, php, values } = open();
    const releases = state({ options: { section: [{ value: 'client', label: 'Client' }] } });
    form.change('kind', 'release');
    form.change('section', 'client');
    await vi.advanceTimersByTimeAsync(0);
    await php.at(0).answer({}, releases);
    form.change('kind', 'event');
    await vi.advanceTimersByTimeAsync(0);
    form.change('kind', 'release');
    await php.at(1).answer({ section: '' }, state({ options: { section: [] } }));
    expect(values().section).toBe('client');
    await vi.advanceTimersByTimeAsync(0);
    await php.at(2).answer({}, releases);
    expect(values().section).toBe('client');
  });

  it('shows and requires what a switch says before the server answers, and then what the server says', async () => {
    const switches = { is_published: { on: { hidden: [], required: ['title', 'date'] }, off: { hidden: ['date'], required: ['title'] } } };
    const { form, php } = open(undefined, state({ switches }));
    form.change('is_published', true);
    expect(form.snapshot().state).toMatchObject({ hidden: [], required: ['title', 'date'] });
    await vi.advanceTimersByTimeAsync(0);
    await php.at(0).answer({}, state({ hidden: ['other'], switches }));
    expect(form.snapshot().state.hidden).toEqual(['other']);
    form.change('is_published', false);
    expect(form.snapshot().state.hidden).toEqual(['date']);
  });
});

describe('failing', () => {
  it('asks again by itself, and then with a button, losing nothing', async () => {
    const { form, php, type, values } = open();
    type('title', 'One');
    await vi.advanceTimersByTimeAsync(250);
    await php.at(0).fail(new ApiError(500, 'Broken.'));
    expect(form.snapshot().trouble).toBeNull();
    await vi.advanceTimersByTimeAsync(1000);
    await php.at(1).fail(new ApiError(0, 'No answer.'));
    await vi.advanceTimersByTimeAsync(3000);
    await php.at(2).fail(new ApiError(0, 'No answer.'));
    expect(form.snapshot().trouble).toBe('No answer.');
    expect(values().title).toBe('One');
    form.retry();
    expect(form.snapshot().trouble).toBeNull();
    await vi.advanceTimersByTimeAsync(0);
    expect(php.at(3).change).toMatchObject({ changed: ['title'], values: { title: 'One' } });
    await php.at(3).answer({ slug: 'one' });
    expect(values().slug).toBe('one');
  });

  it('asks for a lost change together with the next one', async () => {
    const { form, php, type } = open();
    type('title', 'One');
    await vi.advanceTimersByTimeAsync(250);
    await php.at(0).fail(new ApiError(503, 'Busy.'));
    form.change('kind', 'event');
    await vi.advanceTimersByTimeAsync(0);
    expect(php.at(1).change.changed).toEqual(['title', 'kind']);
    await php.at(1).answer({});
    form.change('kind', '');
    await vi.advanceTimersByTimeAsync(0);
    expect(php.at(2).change.changed).toEqual(['kind']);
  });

  it('does not repeat what the server refused', async () => {
    const { form, php, type } = open();
    type('title', 'One');
    await vi.advanceTimersByTimeAsync(250);
    await php.at(0).fail(new ApiError(422, 'Refused.'));
    expect(form.snapshot().trouble).toBe('Refused.');
    await vi.advanceTimersByTimeAsync(20_000);
    expect(php.asked).toHaveLength(1);
  });

  it('takes an answer that does not come as lost', async () => {
    const { php, type } = open();
    type('title', 'One');
    await vi.advanceTimersByTimeAsync(250 + 10_000);
    expect(php.at(0).signal.aborted).toBe(true);
  });

  it('asks nothing after the form is left', async () => {
    const { form, php, type } = open();
    type('title', 'One');
    form.close();
    await vi.advanceTimersByTimeAsync(20_000);
    expect(php.asked).toHaveLength(0);
  });
});
