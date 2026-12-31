import { useCallback, useEffect, useRef, useState, useSyncExternalStore, type KeyboardEvent, type ReactNode, type RefObject } from 'react';
import { hold } from '../address';
import { ApiError, ask, once, said } from '../api';
import { MarkOf } from '../Marks';
import { Question } from '../parts/Dialog';
import { isMac, MOD } from '../parts/keys';
import type { Act, Block, Changed, Done, FieldValue, FormStart } from '../protocol';
import { fieldsOf } from './Changes';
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
  /** Whether it stands open in a page and is never closed, so that there is nothing to cancel. */
  isBare?: boolean;
  /** Begins anew with what the server has, of a form of something that is there already. */
  discard?: () => void;
  /** What stands over the fields and is no part of them. */
  title?: ReactNode;
  children: ReactNode;
}

export function Form({ start, blocks, color, save, done, cancel, leave, isScreen = false, isBare = false, discard, title, children }: Props) {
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
  // The keys for it are the browser's own for saving a page, wherever one stands on the screen.
  const saves = useRef(submit);
  saves.current = submit;
  useEffect(() => {
    if (!isScreen) return;
    const save = (event: globalThis.KeyboardEvent) => {
      if (event.key.toLowerCase() !== 's' || !(event.ctrlKey || event.metaKey) || event.shiftKey || event.altKey) return;
      event.preventDefault();
      if (document.querySelector('dialog[open]') === null) void saves.current();
    };
    document.addEventListener('keydown', save);
    return () => document.removeEventListener('keydown', save);
  }, [isScreen]);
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

  const messages = (
    <>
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
    </>
  );
  const isEdit = start.key !== undefined && start.action === undefined;
  const changed = isScreen && isEdit ? form.changed() : [];
  const hint = isScreen ? `${MOD} S` : `${MOD} Enter`;
  const shortcuts = isScreen ? `${isMac ? 'Meta' : 'Control'}+S ${isMac ? 'Meta' : 'Control'}+Enter` : `${isMac ? 'Meta' : 'Control'}+Enter`;
  const main = (
    <button className={`button ${color === 'red' ? 'danger' : 'main'} ${isScreen && isEdit && !unsaved ? 'idle' : ''}`} aria-disabled={view.saving} aria-keyshortcuts={shortcuts} data-tip={hint}>
      {view.saving && <span className="spin" />}
      {start.button}
      {view.saving && <span className="sr-only">, working</span>}
    </button>
  );
  const cancels = !isBare && (
    <button type="button" className="button" aria-disabled={view.saving} onClick={() => away(cancel)}>
      Cancel
    </button>
  );
  return (
    <>
      <form
        ref={box}
        className={`form ${isScreen ? 'whole' : ''}`}
        noValidate
        aria-busy={view.saving}
        onKeyDown={keys}
        onSubmit={(event) => {
          event.preventDefault();
          event.stopPropagation();
          void submit();
        }}
      >
        <FormContext value={{ form, view }}>
          {isScreen ? (
            <>
              <div className="page" data-scroller>
                <div className="inner">
                  {title}
                  {messages}
                  {children}
                </div>
              </div>
              <div className="savebar">
                <p className="state" role="status">
                  {view.saving ? 'Saving…' : named.length > 0 ? <strong className="bad">{`${named.length} ${named.length === 1 ? 'field' : 'fields'} to look at`}</strong> : <State unsaved={unsaved} isEdit={isEdit} changed={changed} blocks={blocks} />}
                </p>
                {discard !== undefined && unsaved ? (
                  <button
                    type="button"
                    className="button"
                    aria-disabled={view.saving}
                    onClick={() => {
                      if (view.saving) return;
                      release.current();
                      discard();
                    }}
                  >
                    Discard
                  </button>
                ) : (
                  cancels
                )}
                {main}
              </div>
            </>
          ) : (
            <>
              {messages}
              {children}
              <div className="answers">
                {main}
                {cancels}
              </div>
            </>
          )}
        </FormContext>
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

/** What there is to save, by the fields' names. */
function State({ unsaved, isEdit, changed, blocks }: { unsaved: boolean; isEdit: boolean; changed: string[]; blocks: Block[] }) {
  if (!unsaved) return isEdit ? 'No changes' : '';
  if (!isEdit) return 'Not saved yet';
  const labels = fieldsOf(blocks).filter(({ name }) => changed.includes(name));
  return (
    <>
      <strong>{`${changed.length} unsaved ${changed.length === 1 ? 'change' : 'changes'}`}</strong>
      <span className="which">{labels.length > 0 && `: ${labels.map(({ label }) => label.toLowerCase()).join(', ')}`}</span>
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
