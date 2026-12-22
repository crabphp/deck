import { ApiError } from '../api';
import type { Change, Changed, FieldValue, FormStart, FormState } from '../protocol';

/** How long to wait after a key, so that a word is one question and not one for each letter. */
const PAUSE = 250;
/** How long to wait before asking again when nothing answered, once and then again. */
const AGAIN = [1000, 3000];
/** After this the answer is taken as lost. */
const LOST = 10_000;

export interface FormView {
  values: Record<string, FieldValue>;
  state: FormState;
  /** What stands in the way of an answer, when asking again did not help. */
  trouble: string | null;
  /** How often the server has written in each field, so that a field can tell its writing from the person's. */
  written: Record<string, number>;
}

export type Send = (change: Change, signal: AbortSignal) => Promise<Changed>;

/**
 * A form as it is filled in. The person's own typing is always kept: the
 * server is asked after a change to a live field, and its answer is used only
 * while it still answers what stands in the form.
 *
 * - Each question has the whole form and every live field changed since the
 *   last answer that was used, so an answer that is lost loses nothing.
 * - Only the answer to the last question counts, and only when no live field
 *   has changed since it was asked; another question is then on its way.
 * - A field the person changed after the question is not written over.
 */
export class LiveForm {
  private view: FormView;
  private readonly listeners = new Set<() => void>();
  private readonly byHand = new Set<string>();
  private readonly unanswered = new Set<string>();
  /** Counts the person's changes; for each field, the count at its last. */
  private changes = 0;
  private readonly changedAt: Record<string, number> = {};
  private lastLiveChange = 0;
  private turn = 0;
  private failures = 0;
  private timer: ReturnType<typeof setTimeout> | undefined;
  private asking: AbortController | undefined;

  constructor(
    private readonly start: FormStart,
    private readonly live: ReadonlySet<string>,
    private readonly send: Send,
  ) {
    this.view = { values: { ...start.values }, state: start.state, trouble: null, written: {} };
  }

  readonly subscribe = (listener: () => void): (() => void) => {
    this.listeners.add(listener);
    return () => this.listeners.delete(listener);
  };

  readonly snapshot = (): FormView => this.view;

  /** The person changed a field. One that is typed in is asked about after a pause, a choice at once. */
  change(name: string, value: FieldValue, typed = false): void {
    this.changedAt[name] = ++this.changes;
    this.byHand.add(name);
    let state = this.view.state;
    const known = typeof value === 'boolean' ? state.switches[name]?.[value ? 'on' : 'off'] : undefined;
    if (known !== undefined) state = { ...state, ...known };
    this.show({ values: { ...this.view.values, [name]: value }, state });
    if (!this.live.has(name)) return;
    this.lastLiveChange = this.changes;
    this.unanswered.add(name);
    this.failures = 0;
    this.askAfter(typed ? PAUSE : 0);
  }

  /** Asks again after the server could not be reached. */
  retry(): void {
    this.failures = 0;
    this.show({ trouble: null });
    this.askAfter(0);
  }

  /** The form is left: nothing more is asked or used. */
  close(): void {
    clearTimeout(this.timer);
    this.turn++;
    this.asking?.abort();
  }

  private askAfter(wait: number): void {
    clearTimeout(this.timer);
    this.timer = setTimeout(() => void this.ask(), wait);
  }

  private async ask(): Promise<void> {
    const turn = ++this.turn;
    const askedAt = this.changes;
    this.asking?.abort();
    const asking = (this.asking = new AbortController());
    const lost = setTimeout(() => asking.abort(), LOST);
    try {
      const answer = await this.send(
        {
          resource: this.start.resource,
          turn,
          values: this.view.values,
          changed: [...this.unanswered],
          byHand: [...this.byHand],
        },
        asking.signal,
      );
      if (this.isCurrent(answer.turn, askedAt)) this.use(answer, askedAt);
    } catch (error) {
      if (this.isCurrent(turn, askedAt)) this.failed(error);
    } finally {
      clearTimeout(lost);
    }
  }

  private isCurrent(turn: number, askedAt: number): boolean {
    return turn === this.turn && this.lastLiveChange <= askedAt;
  }

  private use(answer: Changed, askedAt: number): void {
    const values = { ...this.view.values };
    const written = { ...this.view.written };
    const write = (name: string, value: FieldValue) => {
      if (values[name] === value) return;
      values[name] = value;
      written[name] = (written[name] ?? 0) + 1;
      this.byHand.delete(name);
    };
    for (const [name, value] of Object.entries(answer.set)) {
      if ((this.changedAt[name] ?? 0) <= askedAt) write(name, value);
    }
    // A choice made from the old options while the new ones were on their way.
    for (const [name, options] of Object.entries(answer.state.options)) {
      if (values[name] !== '' && !options.some((option) => option.value === values[name])) write(name, '');
    }
    this.unanswered.clear();
    this.failures = 0;
    this.show({ values, written, state: answer.state, trouble: null });
  }

  private failed(error: unknown): void {
    const wait = error instanceof ApiError && !error.passing ? undefined : AGAIN[this.failures];
    if (wait === undefined) {
      this.show({ trouble: error instanceof ApiError ? error.message : 'The server did not answer.' });
      return;
    }
    this.failures++;
    this.askAfter(wait);
  }

  private show(change: Partial<FormView>): void {
    this.view = { ...this.view, ...change };
    this.listeners.forEach((listener) => listener());
  }
}
