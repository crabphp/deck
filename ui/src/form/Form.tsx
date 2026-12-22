import { useCallback, useEffect, useRef, useState, useSyncExternalStore, type KeyboardEvent, type ReactNode, type RefObject } from 'react';
import { hold } from '../address';
import { ApiError, ask, once, said } from '../api';
import { MarkOf } from '../Marks';
import { Question } from '../parts/Dialog';
import type { Act, Block, Changed, Done, FieldValue, FormStart } from '../protocol';
import { FormContext } from './context';
import { LiveForm, type Send } from './live';

const send: Send = (change, signal) => ask<Changed>('/live', { body: change, signal });

/** The names of the fields of which something is so. What is in a repeater is its own matter: nothing there is live. */
function namesOf(blocks: Block[], is: (block: Block) => boolean): Set<string> {
  const names = new Set<string>();
  for (const block of blocks) {
    if ('in' in block && block.is !== 'repeater') namesOf(block.in, is).forEach((name) => names.add(name));
    if ('name' in block && is(block)) names.add(block.name);
  }
  return names;
}

/** The fields that ask the server when they change. */
export const liveFields = (blocks: Block[]): Set<string> => namesOf(blocks, (block) => 'live' in block && block.live === true);

/** What is sent to be saved. */
export interface Saved {
  values: Record<string, FieldValue>;
  changed: string[];
  /** What each field that was changed held when the form was opened. Only of a row that is there already. */
  opened: Record<string, FieldValue>;
  once: string;
}

interface Props {
  start: FormStart;
  blocks: Block[];
  color?: Act['color'];
  save: (saved: Saved) => Promise<Done>;
  /** It was saved, and the form may go. */
  done: (answer: Done) => void;
  /** The form may go without having been saved. */
  cancel: () => void;
  /** Given what leaves the form after asking, for whatever has a way out of its own around it. */
  leave?: RefObject<() => void>;
  /** Whether it is a screen of its own, whose buttons stay at the bottom of the window. */
  isScreen?: boolean;
  children: ReactNode;
}

const isMac = /Mac|iPhone|iPad/.test(navigator.platform);

export function Form({ start, blocks, color, save, done, cancel, leave, isScreen = false, children }: Props) {
  const [form] = useState(() => new LiveForm(start, liveFields(blocks), send, namesOf(blocks, (block) => block.is === 'select' && block.search === true)));
  const view = useSyncExternalStore(form.subscribe, form.snapshot);
  const box = useRef<HTMLFormElement>(null);
  const [problem, setProblem] = useState<{ message: string; errors: Record<string, string[]>; again: boolean } | null>(null);
  /** What is to be done once someone has said that what they wrote may go. */
  const [wish, setWish] = useState<{ go: () => void } | null>(null);
  const isSaving = useRef(false);
  /** The number of this wish to save, for as long as the same is meant by it. */
  const number = useRef({ of: '', once: '' });
  const release = useRef(() => {});
  useEffect(() => () => form.close(), [form]);

  const { unsaved } = view;
  useEffect(() => {
    if (!unsaved) return;
    release.current = hold((go) => setWish({ go }));
    return () => release.current();
  }, [unsaved]);
  const away = useCallback(
    (go: () => void) => {
      const leaves = () => {
        release.current();
        go();
      };
      if (form.snapshot().saving) return;
      if (form.snapshot().unsaved) setWish({ go: leaves });
      else leaves();
    },
    [form],
  );
  if (leave !== undefined) leave.current = () => away(cancel);

  /** Brings the first field with an error into view and goes to it. */
  const goToFirst = (errors: Record<string, string[]>) => {
    const fields = [...(box.current?.querySelectorAll<HTMLElement>('[data-path]') ?? [])];
    const first = fields.find((field) => errors[field.dataset.path ?? ''] !== undefined);
    if (first !== undefined) goToField(first);
    else box.current?.querySelector<HTMLElement>('.problem')?.focus();
  };

  const submit = async () => {
    if (isSaving.current) return;
    isSaving.current = true;
    setProblem(null);
    const missing = await form.hold();
    if (missing.length > 0) {
      form.free(form.snapshot().errors);
      isSaving.current = false;
      setProblem({ message: 'Not saved: a file did not arrive. Send it again, or close its message to save without it.', errors: {}, again: false });
      box.current?.querySelector(`[data-file="${CSS.escape(missing[0] ?? '')}"]`)?.scrollIntoView({ block: 'center' });
      return;
    }
    const { values } = form.snapshot();
    const changed = form.changed();
    const of = JSON.stringify(values);
    if (number.current.of !== of) number.current = { of, once: once() };
    try {
      const answer = await save({ values, changed, opened: form.opened(changed), once: number.current.once });
      release.current();
      done(answer);
    } catch (failure) {
      const isLost = failure instanceof ApiError && failure.status === 0;
      if (!isLost) number.current = { of: '', once: '' };
      const errors = failure instanceof ApiError ? failure.fields : {};
      form.free(errors);
      if (failure instanceof ApiError && failure.now !== undefined) form.meanwhile(failure.now);
      setProblem({ message: said(failure), errors, again: failure instanceof ApiError && failure.passing });
      isSaving.current = false;
      // The errors stand in the page only after it has been drawn once more.
      requestAnimationFrame(() => goToFirst(errors));
    }
  };
  const keys = (event: KeyboardEvent<HTMLFormElement>) => {
    if (event.key !== 'Enter' || event.defaultPrevented) return;
    if (event.ctrlKey || event.metaKey) {
      event.preventDefault();
      void submit();
    }
  };
  // A field that was changed is right until the server says otherwise.
  const named = Object.entries(problem?.errors ?? {}).filter(([path]) => view.errors[path] !== undefined);
  const isStill = problem !== null && (named.length > 0 || Object.keys(problem.errors).length === 0);

  return (
    <>
      <form
        ref={box}
        className="form"
        noValidate
        aria-busy={view.saving}
        onKeyDown={keys}
        onSubmit={(event) => {
          event.preventDefault();
          void submit();
        }}
      >
        <div role="alert">
          {isStill && (
            <div className="note red problem" tabIndex={-1}>
              <p>
                {problem.message}
                {problem.again && ' What you wrote is kept.'}
              </p>
              {named.length > 0 && (
                <ul>
                  {named.flatMap(([path, messages]) =>
                    messages.map((message) => (
                      <li key={`${path} ${message}`}>
                        <button
                          type="button"
                          className="link"
                          onClick={() => {
                            const field = box.current?.querySelector<HTMLElement>(`[data-path="${CSS.escape(path)}"]`);
                            if (field) goToField(field);
                          }}
                        >
                          {whichRow(path)}
                          {message}
                        </button>
                      </li>
                    )),
                  )}
                </ul>
              )}
            </div>
          )}
        </div>
        <div aria-live="polite">
          {view.trouble !== null && (
            <p className="note orange">
              Not up to date. {view.trouble} What you wrote is kept.{' '}
              <button type="button" className="button" onClick={() => form.retry()}>
                Try again
              </button>
            </p>
          )}
        </div>
        <FormContext value={{ form, view }}>{children}</FormContext>
        <div className={isScreen ? 'savebar' : 'answers'}>
          <button className={`button ${color === 'red' ? 'danger' : 'main'}`} aria-disabled={view.saving} aria-keyshortcuts={isMac ? 'Meta+Enter' : 'Control+Enter'} data-tip={isMac ? '⌘ Enter' : 'Ctrl Enter'}>
            {view.saving && <span className="spin" />}
            {start.button}
            {view.saving && <span className="sr-only">, working</span>}
          </button>
          <button type="button" className="button" aria-disabled={view.saving} onClick={() => away(cancel)}>
            Cancel
          </button>
          {isScreen && (
            <span className="state" aria-hidden="true">
              {view.saving ? 'Saving…' : unsaved ? 'Not saved yet' : ''}
            </span>
          )}
        </div>
      </form>
      {wish !== null && (
        <Question
          title="Leave without saving?"
          text="What you changed here is not saved, and will be lost."
          yes="Leave"
          no="Stay"
          red
          answer={(isYes) => {
            setWish(null);
            if (isYes) wish.go();
          }}
        />
      )}
    </>
  );
}

/** In which row of a repeater an error is. Its sentence names only the field. */
function whichRow(path: string): ReactNode {
  const row = /^[^.]+\.(\d+)\./.exec(path)?.[1];
  return row === undefined ? null : `Row ${Number(row) + 1}: `;
}

function goToField(field: HTMLElement): void {
  // It may stand in a part that is closed.
  for (let around = field.closest('details'); around !== null; around = around.parentElement?.closest('details') ?? null) around.open = true;
  field.scrollIntoView({ block: 'center' });
  const inside = [...field.querySelectorAll<HTMLElement>('input, textarea, select, button, [tabindex]')].find((one) => one.checkVisibility() && one.tabIndex >= 0);
  inside?.focus({ preventScroll: true });
}

/** The mark before what is wrong with a field. */
export function Wrong({ id, messages }: { id: string; messages: string[] | undefined }) {
  if (messages === undefined) return null;
  return (
    <small id={id} className="wrong">
      <MarkOf mark="warning" />
      <span>{messages.join(' ')}</span>
    </small>
  );
}
