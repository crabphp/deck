import { useRef, useState, type FormEvent } from 'react';
import { root } from '../api';
import { MarkOf } from '../Marks';
import { Dialog } from '../parts/Dialog';
import { Menu } from '../parts/Menu';
import { readKept, writeKept } from '../parts/settings';
import { tell } from '../parts/told';
import type { Counts, List, View } from '../protocol';
import { person } from '../session';
import { isView, kept, meaning } from './query';

const LONGEST = 40;

/** The views someone made themselves, kept in their browser: another who signs in there has their own. */
export function useOwnViews(resource: string) {
  const place = `deck:views:${root()}${resource}:${person() ?? ''}`;
  const [views, setViews] = useState(() => readKept<unknown[]>(place, [], Array.isArray).filter(isView));
  const keep = (next: View[]) => {
    setViews(next);
    writeKept(place, next);
  };
  return [views, keep] as const;
}

export interface ViewsProps {
  name: string;
  list: List;
  /** The order the list is in by itself. */
  usual: string | null;
  query: string;
  counts: Counts | null;
  own: View[];
  keep: (views: View[]) => void;
  set: (query: string) => void;
}

/**
 * The settings of a list that have a name, as tabs over it: those that PHP
 * says, and those that someone kept. When what is set is none of them, it can be kept as one.
 */
export function Views({ name, list, usual, query, counts, own, keep, set }: ViewsProps) {
  const [picked, pick] = useState<string | null>(null);
  const [asking, ask] = useState<'new' | 'name' | null>(null);
  const said = list.views ?? [{ label: `All ${name.toLowerCase()}`, query: '' }];
  const now = meaning(query, list.filters, usual);
  const isNow = (view: View) => meaning(view.query, list.filters, usual) === now;
  const all = [...said, ...own];
  const exact = all.find((view) => view.label === picked && isNow(view)) ?? all.find(isNow);
  const current = exact ?? all.find(({ label }) => label === picked) ?? said[0];
  const mine = exact !== undefined && own.includes(exact) ? exact : undefined;
  const show = (view: View) => {
    pick(view.label);
    set(view.query);
  };
  return (
    <div className="views" role="group" aria-label="Views">
      {all.map((view) => (
        <button key={view.label} type="button" className="view" aria-pressed={view === current} onClick={() => show(view)}>
          {view.label}
          {(view.query === '' && list.views === undefined ? counts?.all : counts?.views?.[view.label]) !== undefined && !own.includes(view) && (
            <small>{(view.query === '' && list.views === undefined ? counts?.all : counts?.views?.[view.label])?.toLocaleString('en')}</small>
          )}
        </button>
      ))}
      {mine !== undefined && (
        <Menu
          className="plain"
          label={`The view ${mine.label}`}
          button={
            <>
              <MarkOf mark="dots" />
              <span className="sr-only">Change the view {mine.label}</span>
            </>
          }
        >
          <button type="button" className="choice" onClick={() => ask('name')}>
            <MarkOf mark="edit" />
            Rename
          </button>
          <button
            type="button"
            className="choice red"
            onClick={() => {
              keep(own.filter((view) => view !== mine));
              tell(`Deleted the view “${mine.label}”`);
              if (said[0] !== undefined) show(said[0]);
            }}
          >
            <MarkOf mark="trash" />
            Delete view
          </button>
        </Menu>
      )}
      {exact === undefined && (
        <>
          <button type="button" className="button small" onClick={() => ask('new')}>
            <MarkOf mark="save" />
            Save view
          </button>
          <button type="button" className="link" onClick={() => current !== undefined && show(current)}>
            Reset
          </button>
        </>
      )}
      {asking !== null && (
        <Name
          title={asking === 'new' ? 'Save this view' : 'Rename the view'}
          text={asking === 'new' ? 'Keeps the search, the filters and the order as a tab, in this browser.' : 'Only the name changes.'}
          button={asking === 'new' ? 'Save view' : 'Rename'}
          start={asking === 'new' ? '' : (mine?.label ?? '')}
          taken={all.filter((view) => asking === 'new' || view !== mine).map(({ label }) => label)}
          close={() => ask(null)}
          done={(label) => {
            ask(null);
            pick(label);
            keep(asking === 'new' ? [...own, { label, query: kept(query) }] : own.map((view) => (view === mine ? { ...view, label } : view)));
            if (asking === 'new') tell(`Saved the view “${label}”`);
          }}
        />
      )}
    </div>
  );
}

function Name({ title, text, button, start, taken, close, done }: { title: string; text: string; button: string; start: string; taken: string[]; close: () => void; done: (name: string) => void }) {
  const [error, setError] = useState<string | null>(null);
  const field = useRef<HTMLInputElement>(null);
  const send = (event: FormEvent) => {
    event.preventDefault();
    // It lies in the page over a list, whose own form must not be sent with it.
    event.stopPropagation();
    const name = field.current?.value.trim() ?? '';
    const wrong = name === '' ? 'Write a name for the view.' : taken.includes(name) ? 'There is a view of this name already.' : null;
    if (wrong === null) done(name);
    else {
      setError(wrong);
      field.current?.focus();
    }
  };
  return (
    <Dialog title={title} text={text} close={close}>
      <form className="naming" noValidate onSubmit={send}>
        <div className={`field ${error === null ? '' : 'is-wrong'}`}>
          <label htmlFor="view-name">Name</label>
          <input ref={field} id="view-name" className="input" maxLength={LONGEST} autoComplete="off" defaultValue={start} aria-invalid={error === null ? undefined : true} aria-describedby={error === null ? undefined : 'view-name-wrong'} />
          {error !== null && (
            <small id="view-name-wrong" className="wrong" role="alert">
              <MarkOf mark="warning" />
              <span>{error}</span>
            </small>
          )}
        </div>
        <div className="answers">
          <button className="button main">{button}</button>
          <button type="button" className="button" onClick={close}>
            Cancel
          </button>
        </div>
      </form>
    </Dialog>
  );
}
