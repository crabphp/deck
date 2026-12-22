import { useEffect, useState, type KeyboardEvent, type MouseEvent } from 'react';
import { ask, said } from '../api';
import { textOf, useField, useHidden } from '../form/context';
import { turn, type Turn } from '../form/markdown';
import { MarkOf } from '../Marks';
import type { MarkdownBlock, Preview } from '../protocol';
import { Labelled, Letters, useCursor } from './Inputs';

const TURNS: { turn: Turn; label: string; key?: string }[] = [
  { turn: 'bold', label: 'Bold', key: 'b' },
  { turn: 'italic', label: 'Italic', key: 'i' },
  { turn: 'heading', label: 'Heading' },
  { turn: 'link', label: 'Link', key: 'k' },
  { turn: 'bullets', label: 'List' },
  { turn: 'numbers', label: 'Numbered list' },
  { turn: 'quote', label: 'Quote' },
  { turn: 'source', label: 'Code' },
];

export function Markdown({ block }: { block: MarkdownBlock }) {
  const field = useField(block);
  const ref = useCursor<HTMLTextAreaElement>(field.written);
  const [isSeen, setSeen] = useState(false);
  /** The buttons are one stop of the tab key, and the arrows go through them. */
  const [at, setAt] = useState(0);
  if (useHidden(block.id)) return null;
  const text = textOf(field.value);

  const act = (what: Turn) => {
    const area = ref.current;
    if (area === null) return;
    const edit = turn(what, area.value, area.selectionStart, area.selectionEnd);
    area.focus();
    area.setSelectionRange(edit.from, edit.to);
    // So written it can be undone like anything that is typed. A browser that cannot do it is given the whole text.
    const isWritten = edit.text === '' ? document.execCommand('delete') : document.execCommand('insertText', false, edit.text);
    if (!isWritten) field.change(area.value.slice(0, edit.from) + edit.text + area.value.slice(edit.to), true);
    requestAnimationFrame(() => area.setSelectionRange(...edit.select));
  };
  const keys = (event: KeyboardEvent) => {
    if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey) return;
    const found = TURNS.find(({ key }) => key === event.key.toLowerCase());
    if (found === undefined) return;
    event.preventDefault();
    act(found.turn);
  };
  const walk = (event: KeyboardEvent<HTMLDivElement>) => {
    const step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
    if (step === 0) return;
    event.preventDefault();
    const next = (at + step + TURNS.length) % TURNS.length;
    setAt(next);
    event.currentTarget.querySelectorAll('button')[next]?.focus();
  };
  return (
    <Labelled block={block} field={field} foot={<Letters text={text} max={block.max} />}>
      <div className="markdown">
        <div className="bar">
          <div className="tabs" role="group" aria-label={`${block.label}: write it or see it`}>
            <button type="button" aria-pressed={!isSeen} onClick={() => setSeen(false)}>
              Write
            </button>
            <button type="button" aria-pressed={isSeen} onClick={() => setSeen(true)}>
              Preview
            </button>
          </div>
          {!isSeen && (
            <div className="turns" role="toolbar" aria-label="Formatting" aria-controls={field.id} onKeyDown={walk}>
              {TURNS.map(({ turn: what, label }, index) => (
                <button key={what} type="button" className="plain" data-tip={label} tabIndex={index === at ? 0 : -1} onFocus={() => setAt(index)} onMouseDown={(event) => event.preventDefault()} onClick={() => act(what)}>
                  <MarkOf mark={what} />
                  <span className="sr-only">{label}</span>
                </button>
              ))}
            </div>
          )}
        </div>
        {/* It stays in the page behind the preview, so that its undoing and its cursor do. */}
        <textarea {...field.attributes} ref={ref} className="input" hidden={isSeen} placeholder={block.placeholder} value={text} onKeyDown={keys} onChange={(event) => field.change(event.target.value, true)} />
        {isSeen && <Seen text={text} />}
      </div>
    </Labelled>
  );
}

/** How it will look. PHP makes every tag of it: the browser never makes HTML of what was written. */
function Seen({ text }: { text: string }) {
  const [html, setHtml] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [tries, setTries] = useState(0);
  const isEmpty = text.trim() === '';
  useEffect(() => {
    if (isEmpty) return;
    const asking = new AbortController();
    setError(null);
    ask<Preview>('/preview', { body: { text }, signal: asking.signal }).then(
      (answer) => asking.signal.aborted || setHtml(answer.html),
      (failure: unknown) => asking.signal.aborted || setError(said(failure)),
    );
    return () => asking.abort();
  }, [text, isEmpty, tries]);
  if (isEmpty) return <div className="seen none">Nothing is written yet.</div>;
  if (error !== null) {
    return (
      <div className="seen">
        <span role="alert">The preview could not be made. {error}</span>{' '}
        <button type="button" className="link" onClick={() => setTries(tries + 1)}>
          Try again
        </button>
      </div>
    );
  }
  if (html === null) {
    return (
      <div className="seen" role="status">
        <span className="sr-only">Loading</span>
        <span className="bone" />
      </div>
    );
  }
  // A link in it is looked at beside the form, not in place of it.
  const open = (event: MouseEvent<HTMLDivElement>) => {
    const link = event.target instanceof Element ? event.target.closest('a') : null;
    if (link === null) return;
    event.preventDefault();
    if (/^https?:$/.test(link.protocol)) window.open(link.href, '_blank', 'noopener');
  };
  return <div className="seen prose" tabIndex={0} role="region" aria-label="Preview" onClick={open} dangerouslySetInnerHTML={{ __html: html }} />;
}
