import { useEffect, useState, useSyncExternalStore, type ReactNode } from 'react';
import { ask } from '../api';
import type { Block, Changed, FormStart } from '../protocol';
import { FormContext } from './context';
import { LiveForm, type Send } from './live';

const send: Send = (change, signal) => ask<Changed>('/live', { body: change, signal });

/** The fields that ask the server when they change. */
export function liveFields(blocks: Block[]): Set<string> {
  const live = new Set<string>();
  for (const block of blocks) {
    if ('in' in block) liveFields(block.in).forEach((name) => live.add(name));
    if ('live' in block && block.live === true) live.add(block.name);
  }
  return live;
}

export function Form({ start, blocks, children }: { start: FormStart; blocks: Block[]; children: ReactNode }) {
  const [form] = useState(() => new LiveForm(start, liveFields(blocks), send));
  const view = useSyncExternalStore(form.subscribe, form.snapshot);
  useEffect(() => () => form.close(), [form]);
  return (
    <form noValidate onSubmit={(event) => event.preventDefault()}>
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
    </form>
  );
}
