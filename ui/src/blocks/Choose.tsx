import { useEffect, useId, useLayoutEffect, useRef, useState, type KeyboardEvent } from 'react';
import { ask, said } from '../api';
import { listOf, textOf, useForm, type Field } from '../form/context';
import { whose } from '../form/live';
import { MarkOf } from '../Marks';
import type { Option, Options, SelectBlock } from '../protocol';
import { Labelled } from './Inputs';

const PAUSE = 200;

/** Words without their marks and capitals, so that "nguyen" finds "Nguyễn". */
const plain = (text: string): string => text.normalize('NFD').replace(/\p{M}/gu, '').replace(/đ/gi, 'd').toLowerCase();

/** A select that is written in to find something, or of which several can be chosen. */
export function Choose({ block, field }: { block: SelectBlock; field: Field }) {
  const { form } = useForm();
  const isMany = block.many === true;
  const chosen = isMany ? listOf(field.value) : [textOf(field.value)].filter(Boolean);
  const [open, setOpen] = useState(false);
  const [text, setText] = useState('');
  const [at, setAt] = useState(0);
  const input = useRef<HTMLInputElement>(null);
  const list = useRef<HTMLDivElement>(null);
  const id = useId();
  const found = useOptions(block, field, open, text);
  const known = [...(block.options ?? []), ...(field.offered ?? [])];
  const labelOf = (value: string): string => known.find((option) => option.value === value)?.label ?? form.labels.get(`${field.name} ${value}`) ?? value;
  const active = Math.min(at, found.options.length - 1);
  const isClosed = !open;
  const close = () => {
    setOpen(false);
    setText('');
  };

  const count = found.options.length;
  // It begins at what is chosen, and in a search at the first that was found.
  useEffect(() => setAt(text === '' && !isMany ? Math.max(0, found.options.findIndex(({ value }) => value === chosen[0])) : 0), [text, open, count]);
  usePlaced(open, input, list);
  useEffect(() => {
    document.getElementById(`${id}-${active}`)?.scrollIntoView({ block: 'nearest' });
  }, [active, id, open]);

  const choose = (option: Option) => {
    form.labels.set(`${field.name} ${option.value}`, option.label);
    if (isMany) {
      field.change(chosen.includes(option.value) ? chosen.filter((value) => value !== option.value) : [...chosen, option.value]);
      // What was looked for has been found, and the next is something else.
      if (text !== '') setText('');
    } else {
      field.change(option.value);
      close();
    }
  };
  const remove = (value: string) => {
    field.change(isMany ? chosen.filter((one) => one !== value) : '');
    input.current?.focus();
  };
  const keys = (event: KeyboardEvent) => {
    if (event.nativeEvent.isComposing || event.ctrlKey || event.metaKey) return;
    const { key } = event;
    if (key === 'ArrowDown' || key === 'ArrowUp') {
      event.preventDefault();
      if (isClosed) setOpen(true);
      else if (found.options.length > 0) setAt((active + (key === 'ArrowDown' ? 1 : -1) + found.options.length) % found.options.length);
    } else if (key === 'Enter') {
      // It chooses, and does not send the form.
      event.preventDefault();
      const option = found.options[active];
      if (isClosed) setOpen(true);
      else if (option !== undefined && !found.old) choose(option);
    } else if (key === 'Escape' && open) {
      // Only the list closes, not the dialog around it.
      event.preventDefault();
      event.stopPropagation();
      close();
    } else if (key === 'Backspace' && text === '' && isMany && chosen.length > 0) {
      field.change(chosen.slice(0, -1));
    }
  };
  const [first] = chosen;
  const label = !isMany && first !== undefined ? labelOf(first) : '';
  return (
    <Labelled block={block} field={field}>
      <div className={`choose input ${isMany && chosen.length > 0 ? 'has-chips' : ''}`} onClick={(event) => event.target === event.currentTarget && input.current?.focus()}>
        {isMany &&
          chosen.map((value) => (
            <span key={value} className="chip">
              {labelOf(value)}
              <button type="button" className="plain" aria-label={`Remove ${labelOf(value)}`} onClick={() => remove(value)}>
                <MarkOf mark="close" />
              </button>
            </span>
          ))}
        <input
          {...field.attributes}
          ref={input}
          type="text"
          role="combobox"
          aria-expanded={open}
          aria-controls={`${id}-list`}
          aria-autocomplete="list"
          aria-activedescendant={open && active >= 0 ? `${id}-${active}` : undefined}
          autoComplete="off"
          spellCheck={false}
          placeholder={label !== '' ? label : chosen.length > 0 ? 'Add another' : (block.placeholder ?? (block.search === true ? 'Search' : 'Choose'))}
          // While it is looked for, what is chosen now stands behind what is typed.
          value={open || label === '' ? text : label}
          onChange={(event) => {
            // The first letter begins a search: it does not go on from the name that stood there.
            const next = event.target.value;
            setText(isClosed && label !== '' ? next.replace(label, '') : next);
            setOpen(true);
          }}
          onClick={() => setOpen(true)}
          onKeyDown={keys}
          onBlur={close}
        />
        {!isMany && first !== undefined ? (
          <button type="button" className="plain" aria-label={`Take away ${label}`} onClick={() => remove(first)}>
            <MarkOf mark="close" />
          </button>
        ) : (
          <MarkOf mark="chevron" />
        )}
      </div>
      {/* A press in it does not take the focus from the field, whose leaving would close it. */}
      <div ref={list} popover="manual" className="menu options" onMouseDown={(event) => event.preventDefault()}>
        <ul id={`${id}-list`} role="listbox" aria-label={block.label} aria-multiselectable={isMany || undefined}>
          {found.options.map((option, index) => {
            const isChosen = chosen.includes(option.value);
            return (
              <li key={option.value} id={`${id}-${index}`} role="option" aria-selected={isChosen} className={`choice ${index === active ? 'at' : ''}`} onClick={() => choose(option)} onPointerMove={() => index === active || setAt(index)}>
                <span>{option.label}</span>
                {isChosen && <MarkOf mark="yes" />}
              </li>
            );
          })}
        </ul>
        {found.error !== null ? (
          <p className="says">
            {found.error}{' '}
            <button type="button" className="link" onClick={found.again}>
              Try again
            </button>
          </p>
        ) : (
          found.options.length === 0 && <p className="says">{found.old ? 'Looking…' : text === '' ? 'There is nothing to choose' : `Nothing is called “${text}”`}</p>
        )}
        <span className="sr-only" role="status">
          {open && !found.old ? `${found.options.length} to choose from` : ''}
        </span>
      </div>
    </Labelled>
  );
}

/** What is offered for the words that are typed: found here among all, or on the server when they are many. */
function useOptions(block: SelectBlock, field: Field, open: boolean, text: string) {
  const { form } = useForm();
  const isSearched = block.search === true;
  const [answer, setAnswer] = useState<{ q: string; options: Option[] } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [tries, setTries] = useState(0);
  const q = text.trim();
  useEffect(() => {
    if (!isSearched || !open) return;
    const asking = new AbortController();
    const timer = setTimeout(
      () => {
        setError(null);
        ask<Options>(`/options?${new URLSearchParams({ ...whose(form.start), field: field.name, q })}`, { signal: asking.signal }).then(
          ({ options }) => asking.signal.aborted || setAnswer({ q, options }),
          (failure: unknown) => asking.signal.aborted || setError(said(failure)),
        );
      },
      q === '' ? 0 : PAUSE,
    );
    return () => {
      clearTimeout(timer);
      asking.abort();
    };
  }, [isSearched, open, q, tries, field.name, form]);
  const again = () => setTries(tries + 1);
  if (isSearched) return { options: error === null ? (answer?.options ?? []) : [], old: answer?.q !== q && error === null, error, again };
  const all = block.options ?? field.offered;
  const words = plain(q);
  return { options: (all ?? []).filter(({ label }) => plain(label).includes(words)), old: all === undefined, error: null, again };
}

/** Keeps what opens under a field at the field, also while something around it is scrolled. */
function usePlaced(open: boolean, field: { current: HTMLElement | null }, list: { current: HTMLElement | null }) {
  useLayoutEffect(() => {
    const box = list.current;
    if (!open || box === null) return;
    box.showPopover();
    const place = () => {
      const at = field.current?.closest('.choose')?.getBoundingClientRect();
      if (at === undefined) return;
      const below = innerHeight - at.bottom;
      const isBelow = below > 260 || below > at.top;
      box.style.left = `${at.left}px`;
      box.style.width = `${at.width}px`;
      box.style.maxHeight = `${Math.min(320, (isBelow ? below : at.top) - 16)}px`;
      box.style.top = isBelow ? `${at.bottom + 4}px` : 'auto';
      box.style.bottom = isBelow ? 'auto' : `${innerHeight - at.top + 4}px`;
    };
    place();
    const watch = new ResizeObserver(place);
    if (field.current !== null) watch.observe(field.current.closest('.choose') ?? field.current);
    window.addEventListener('scroll', place, { capture: true, passive: true });
    window.addEventListener('resize', place);
    return () => {
      watch.disconnect();
      window.removeEventListener('scroll', place, { capture: true });
      window.removeEventListener('resize', place);
      if (box.isConnected) box.hidePopover();
    };
  }, [open, field, list]);
}
