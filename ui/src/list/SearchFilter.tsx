import { useEffect, useId, useRef, useState, type KeyboardEvent, type RefObject } from 'react';
import { MarkOf } from '../Marks';
import { useSearched } from '../parts/options';
import type { Filter } from '../protocol';
import { saysOf } from './query';

/**
 * A filter by one of very many: what opens from it is searched on the server.
 *
 * @param whose The list or page it is a filter of, as the server is asked.
 */
export function SearchFilter({ filter, whose, control, set }: { filter: Filter; whose: string; control: RefObject<HTMLElement | null>; set: (value: string | null) => void }) {
  const id = useId();
  const box = useRef<HTMLDivElement>(null);
  const field = useRef<HTMLInputElement>(null);
  const [open, setOpen] = useState(false);
  const [text, setText] = useState('');
  const [at, setAt] = useState(0);
  const found = useSearched(`${whose}&${new URLSearchParams({ filter: filter.name })}`, open, text);
  const { options } = found;
  const active = Math.min(at, options.length - 1);
  useEffect(() => setAt(0), [text, open]);
  useEffect(() => {
    if (open) document.getElementById(`${id}-${active}`)?.scrollIntoView({ block: 'nearest' });
  }, [active, id, open]);
  const choose = (value: string) => {
    set(value);
    box.current?.hidePopover();
    control.current?.focus();
  };
  const place = () => {
    const from = control.current?.closest('.filter')?.getBoundingClientRect();
    if (from === undefined || box.current === null) return;
    const { style } = box.current;
    const width = document.documentElement.clientWidth;
    style.left = `${Math.max(12, Math.min(from.left, width - 12 - Math.min(320, width - 24)))}px`;
    style.top = `${from.bottom + scrollY + 6}px`;
  };
  const keys = (event: KeyboardEvent) => {
    if (event.nativeEvent.isComposing) return;
    const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
    if (step !== undefined && options.length > 0) {
      event.preventDefault();
      setAt((active + step + options.length) % options.length);
    } else if (event.key === 'Enter') {
      event.preventDefault();
      const option = options[active];
      if (option !== undefined && !found.old) choose(option.value);
    }
  };
  const isSet = filter.value !== null;
  return (
    <>
      <button ref={control as RefObject<HTMLButtonElement | null>} type="button" className="face" popoverTarget={id} aria-haspopup="dialog" aria-label={`Filter by ${filter.label}${isSet ? `: ${saysOf(filter)}` : ''}`}>
        <span className="words">{isSet ? `${filter.label}: ${saysOf(filter)}` : filter.label}</span>
        {!isSet && <MarkOf mark="chevron" />}
      </button>
      <div
        ref={box}
        id={id}
        popover="auto"
        className="menu finds options"
        role="dialog"
        aria-label={`Filter by ${filter.label}`}
        onBeforeToggle={(event) => event.newState === 'open' && place()}
        onToggle={(event) => {
          const isOpen = event.newState === 'open';
          setOpen(isOpen);
          if (isOpen) field.current?.focus();
          else setText('');
        }}
      >
        <div className="search">
          <MarkOf mark="search" />
          <input
            ref={field}
            type="text"
            className="input"
            role="combobox"
            aria-expanded="true"
            aria-controls={`${id}-list`}
            aria-autocomplete="list"
            aria-activedescendant={active >= 0 ? `${id}-${active}` : undefined}
            aria-label={`Search ${filter.label}`}
            placeholder="Search"
            autoComplete="off"
            spellCheck={false}
            value={text}
            onChange={(event) => setText(event.target.value)}
            onKeyDown={keys}
          />
        </div>
        <ul id={`${id}-list`} role="listbox" aria-label={filter.label} className={found.old ? 'old' : ''}>
          {options.map((option, index) => (
            <li
              key={option.value}
              id={`${id}-${index}`}
              role="option"
              aria-selected={option.value === filter.value}
              className={`choice ${index === active ? 'at' : ''}`}
              onMouseDown={(event) => event.preventDefault()}
              onClick={() => choose(option.value)}
              onPointerMove={() => index === active || setAt(index)}
            >
              <span>{option.label}</span>
              {option.value === filter.value && <MarkOf mark="yes" />}
            </li>
          ))}
        </ul>
        {found.error !== null ? (
          <p className="says">
            {found.error}{' '}
            <button type="button" className="link" onClick={found.again}>
              Try again
            </button>
          </p>
        ) : (
          options.length === 0 && <p className="says">{found.old ? 'Looking…' : text.trim() === '' ? 'There is nothing to choose' : `Nothing is called “${text.trim()}”`}</p>
        )}
        <span className="sr-only" role="status">
          {open && !found.old ? `${options.length} to choose from` : ''}
        </span>
      </div>
    </>
  );
}
