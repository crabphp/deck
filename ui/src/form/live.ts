import { ApiError } from '../api';
import type { Change, Changed, FieldValue, File, FormStart, FormState, Item, Now } from '../protocol';

/** How long to wait after a key, so that a word is one question and not one for each letter. */
const PAUSE = 250;
/** How long to wait before asking again when nothing answered, once and then again. */
const AGAIN = [1000, 3000];
/** After this the answer is taken as lost. */
const LOST = 10_000;
/** How long saving waits for a live answer that is on its way, before it goes without. */
const PATIENCE = 5000;

export interface FormView {
  values: Record<string, FieldValue>;
  state: FormState;
  /** What stands in the way of an answer, when asking again did not help. */
  trouble: string | null;
  /** How often the server has written in each field, so that a field can tell its writing from the person's. */
  written: Record<string, number>;
  /** What the server found wrong, by the field's name, or by "releases.0.sha1" for one in a repeater. */
  errors: Record<string, string[]>;
  /** The files the form knows, by their ids. */
  files: Record<string, File>;
  /** What the person had written in a field that someone else changed too, while it shows what they wrote. */
  mine: Record<string, FieldValue>;
  /** The fields that someone else changed since the form was opened. */
  theirs: Record<string, FieldValue>;
  /** It is being saved, and nothing can be changed. */
  saving: boolean;
  /** Something was changed by hand and is not saved. */
  unsaved: boolean;
}

/** The fields that say which form it is, wherever something is asked for it. */
export type Whose = Pick<FormStart, 'resource' | 'page' | 'key' | 'action' | 'at' | 'owner' | 'part' | 'on'>;

export const whose = ({ resource, page, key, action, at, owner, part, on }: Whose): Whose => ({
  ...(resource === undefined ? {} : { resource }),
  ...(page === undefined ? {} : { page }),
  ...(key === undefined ? {} : { key }),
  ...(action === undefined ? {} : { action }),
  ...(at === undefined ? {} : { at }),
  ...(owner === undefined ? {} : { owner }),
  ...(part === undefined ? {} : { part }),
  ...(on === undefined ? {} : { on }),
});

/** What tells a repeater's rows apart while they come and go. It is no word, so it is never sent. */
const NUMBER = Symbol('number');
type Numbered = Item & { [NUMBER]?: number };
let numbers = 0;
export const numberOf = (item: Item, index: number): number => (item as Numbered)[NUMBER] ?? -index;
export const numbered = (item: Item): Item => ({ ...item, [NUMBER]: ++numbers }) as Numbered;
const isItems = (value: FieldValue | undefined): value is Item[] => Array.isArray(value) && value.some((one) => typeof one === 'object');
const withNumbers = (value: FieldValue): FieldValue => (isItems(value) ? value.map(numbered) : value);

/** Whether two values are one: a list by what is in it. */
const same = (one: FieldValue | undefined, other: FieldValue | undefined): boolean => one === other || (typeof one === 'object' && JSON.stringify(one) === JSON.stringify(other));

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
  /** What people have chosen from a search is called, by field and value: the server's options do not have it yet. */
  readonly labels = new Map<string, string>();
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
  /** What each field held when the form was opened, or when it was last seen that someone else had changed it. */
  private readonly base: Record<string, FieldValue>;
  /** What is still being sent to the server for the form: each says at its end whether it arrived. */
  private readonly arriving = new Set<Promise<boolean>>();
  /** The fields whose file did not arrive, and still says so. */
  private readonly missing = new Set<string>();

  constructor(
    readonly start: FormStart,
    private readonly live: ReadonlySet<string>,
    private readonly send: Send,
    /** Selects that are searched: what is not among their options may well be offered. */
    private readonly searched: ReadonlySet<string> = new Set(),
  ) {
    this.base = { ...start.values };
    this.view = {
      values: Object.fromEntries(Object.entries(start.values).map(([name, value]) => [name, withNumbers(value)])),
      state: start.state,
      trouble: null,
      written: {},
      errors: {},
      files: start.files ?? {},
      mine: {},
      theirs: {},
      saving: false,
      unsaved: false,
    };
  }

  readonly subscribe = (listener: () => void): (() => void) => {
    this.listeners.add(listener);
    return () => this.listeners.delete(listener);
  };

  readonly snapshot = (): FormView => this.view;

  /** The person changed a field. One that is typed in is asked about after a pause, a choice at once. */
  change(name: string, value: FieldValue, typed = false): void {
    if (!this.view.saving) this.put(name, value, typed);
  }

  /** The person changed a field in a row of a repeater. */
  changeIn(name: string, row: number, field: string, value: FieldValue, typed = false): void {
    if (this.view.saving) return;
    this.putIn(name, row, field, value, typed);
  }

  /** A row more, or one less. What is wrong with the rows after it moves with them. */
  addRow(name: string, values: Record<string, FieldValue>): number {
    const item = numbered({ values: { ...values } });
    this.change(name, [...this.itemsOf(name), item]);
    return numberOf(item, 0);
  }
  removeRow(name: string, row: number): void {
    if (this.view.saving) return;
    const errors: Record<string, string[]> = {};
    for (const [path, messages] of Object.entries(this.view.errors)) {
      const [, index, rest] = path.startsWith(`${name}.`) ? (/^(\d+)(.*)$/.exec(path.slice(name.length + 1)) ?? []) : [];
      if (index === undefined) errors[path] = messages;
      else if (Number(index) !== row) errors[Number(index) > row ? `${name}.${Number(index) - 1}${rest}` : path] = messages;
    }
    this.put(name, this.itemsOf(name).filter((_, index) => index !== row));
    delete errors[name];
    this.show({ errors });
  }

  itemsOf(name: string): Item[] {
    const value = this.view.values[name];
    return Array.isArray(value) ? (value as Item[]) : [];
  }

  /** Something is being sent for the form; saving waits for it. */
  arrives(field: string, arriving: Promise<boolean>): void {
    this.missing.delete(field);
    this.arriving.add(arriving);
    void arriving.then((isThere) => {
      this.arriving.delete(arriving);
      if (!isThere) this.missing.add(field);
    });
  }

  /** Something was refused before it was sent, or is no longer wanted. Until one of the two is settled, saving would leave it out unsaid. */
  misses(field: string, isMissing: boolean): void {
    if (isMissing) this.missing.add(field);
    else this.missing.delete(field);
  }

  /** A file has arrived. It is put in its field also while saving waits for it. */
  arrived(file: File, field: { name: string; row?: number | undefined; inside?: string | undefined }): void {
    this.show({ files: { ...this.view.files, [file.id]: file } });
    if (field.row === undefined || field.inside === undefined) this.put(field.name, [file.id]);
    else {
      // Rows may have gone or moved while it was on its way.
      const index = this.itemsOf(field.name).findIndex((item, at) => numberOf(item, at) === field.row);
      if (index >= 0) this.putIn(field.name, index, field.inside, [file.id]);
    }
  }

  /** The fields that are not what the form opened with, by whoever. */
  changed(): string[] {
    return Object.keys(this.view.values).filter((name) => !same(this.view.values[name], this.base[name]));
  }

  /** What these fields held when the form was opened: the server writes them only when they still do. */
  opened(names: string[]): Record<string, FieldValue> {
    return Object.fromEntries(names.map((name) => [name, (this.base[name] ?? null) as FieldValue]));
  }

  /**
   * Someone else changed fields that are changed here too. Both are kept:
   * what the person wrote stands, and what is there now can be looked at.
   * Saving once more writes over it, as they know of it now.
   */
  meanwhile(now: Now): void {
    Object.assign(this.base, now.values);
    for (const [name, options] of Object.entries(now.options ?? {})) {
      for (const { value, label } of options) this.labels.set(`${name} ${value}`, label);
    }
    // In a repeater what is there now is said at the field: its rows may have moved.
    const theirs = Object.entries(now.values).filter(([name, value]) => !isItems(value) && !isItems(this.view.values[name]));
    const mine = Object.fromEntries(Object.entries(this.view.mine).filter(([name]) => !(name in now.values)));
    this.show({ theirs: { ...this.view.theirs, ...Object.fromEntries(theirs) }, files: { ...this.view.files, ...now.files }, mine });
  }

  /** Shows what someone else wrote in a field, or what the person had written there. What is shown is what is saved. */
  swap(name: string): void {
    const { theirs, mine, values, saving } = this.view;
    const { [name]: hidden, ...others } = mine;
    const [now, next] = [values[name], hidden ?? theirs[name]];
    if (saving || now === undefined || next === undefined) return;
    // What goes from sight is kept as it is, with what was written in it since.
    this.view = { ...this.view, ...(hidden === undefined ? { mine: { ...mine, [name]: now } } : { mine: others, theirs: { ...theirs, [name]: now } }) };
    this.put(name, next);
    this.show({ written: { ...this.view.written, [name]: (this.view.written[name] ?? 0) + 1 } });
  }

  /**
   * Holds the form still until it is known whether it was saved. First comes
   * what is on its way: files, and what the last change to a live field sets.
   *
   * @return The fields whose file did not arrive.
   */
  async hold(): Promise<string[]> {
    this.show({ saving: true });
    await Promise.all(this.arriving);
    await this.settled();
    return [...this.missing];
  }
  free(errors: Record<string, string[]> = {}): void {
    this.show({ saving: false, errors });
  }

  private async settled(): Promise<void> {
    if (this.unanswered.size === 0 || this.view.trouble !== null) return;
    if (this.timer !== undefined) this.askAfter(0);
    await new Promise<void>((done) => {
      const end = () => {
        clearTimeout(patience);
        stop();
        done();
      };
      const patience = setTimeout(end, PATIENCE);
      const stop = this.subscribe(() => {
        if (this.unanswered.size === 0 || this.view.trouble !== null) end();
      });
    });
  }

  private putIn(name: string, row: number, field: string, value: FieldValue, typed = false): void {
    const items = this.itemsOf(name).map((item, index) => (index === row ? { ...item, values: { ...item.values, [field]: value } } : item));
    this.put(name, items, typed, `${name}.${row}.${field}`);
  }

  private put(name: string, value: FieldValue, typed = false, path = name): void {
    this.changedAt[name] = ++this.changes;
    this.byHand.add(name);
    let state = this.view.state;
    const known = typeof value === 'boolean' ? state.switches[name]?.[value ? 'on' : 'off'] : undefined;
    if (known !== undefined) state = { ...state, ...known };
    const { [path]: _, [name]: __, ...errors } = this.view.errors;
    this.view = { ...this.view, values: { ...this.view.values, [name]: value }, state, errors };
    this.show({ unsaved: this.changed().length > 0 });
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
    this.timer = setTimeout(() => {
      this.timer = undefined;
      void this.ask();
    }, wait);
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
          ...whose(this.start),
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
      if (same(values[name], value)) return;
      values[name] = withNumbers(value);
      written[name] = (written[name] ?? 0) + 1;
      this.byHand.delete(name);
    };
    for (const [name, value] of Object.entries(answer.set)) {
      if ((this.changedAt[name] ?? 0) <= askedAt) write(name, value);
    }
    // A choice made from the old options while the new ones were on their way.
    for (const [name, options] of Object.entries(answer.state.options)) {
      const chosen = values[name];
      if (this.searched.has(name) || chosen === undefined || isItems(chosen)) continue;
      const isOffered = (value: unknown) => options.some((option) => option.value === value);
      if (Array.isArray(chosen)) write(name, (chosen as string[]).filter(isOffered));
      else if (chosen !== '' && !isOffered(chosen)) write(name, '');
    }
    this.unanswered.clear();
    this.failures = 0;
    const { errors } = this.view;
    // What the server has just written is no longer what it found wrong.
    const right = Object.fromEntries(Object.entries(errors).filter(([path]) => same(values[path], this.view.values[path])));
    this.show({ values, written, state: answer.state, trouble: null, errors: right });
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
