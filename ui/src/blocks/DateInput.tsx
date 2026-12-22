import { useEffect, useId, useRef, useState, type KeyboardEvent } from 'react';
import { textOf, useField, useHidden } from '../form/context';
import { MarkOf } from '../Marks';
import { daysAfter, isoOf, lengthOf, MONTH_NAMES, monthsAfter, nowIn, parse, read, timeOf, weekdayOf, wordsOf, written, type Day } from '../parts/dates';
import type { DateBlock, DateTimeBlock } from '../protocol';
import { Labelled } from './Inputs';

/**
 * A day, or a day and a time, written as the rest of the panel writes them.
 * It is typed in, in any way that has one meaning, or chosen in the calendar.
 */
export function DateInput({ block }: { block: DateBlock | DateTimeBlock }) {
  const field = useField(block);
  const hasTime = block.is === 'date-time';
  const zone = hasTime ? block.zone : undefined;
  const value = textOf(field.value);
  /** What is typed, for as long as someone is at it. */
  const [text, setText] = useState<string | null>(null);
  const [open, setOpen] = useState(false);
  const input = useRef<HTMLInputElement>(null);
  const box = useRef<HTMLDivElement>(null);
  const id = useId();
  if (useHidden(block.id)) return null;
  const isWrong = text === null && value !== '' && read(value) === null;
  const example = written('2026-12-22T09:00', hasTime);
  const place = () => {
    const from = input.current?.closest('.choose')?.getBoundingClientRect();
    if (from === undefined || box.current === null) return;
    const over = input.current?.closest('.field')?.getBoundingClientRect().top ?? from.top;
    const { style } = box.current;
    const width = document.documentElement.clientWidth;
    const height = hasTime ? 392 : 340;
    // Under the field where there is room for it, over it where that is more, and else wherever it is seen whole.
    const top = from.bottom + 6 + height <= innerHeight ? from.bottom + 6 : over - 4 - height >= 0 ? over - 4 - height : Math.max(6, innerHeight - height - 6);
    style.left = `${Math.max(12, Math.min(from.left, width - 12 - 292))}px`;
    style.top = `${top}px`;
  };
  return (
    <Labelled block={block} field={isWrong && field.errors === undefined ? { ...field, errors: [`This is no date. Write it as ${example}.`] } : field} hint={zone}>
      <div className="choose input dated">
        <input
          {...field.attributes}
          aria-invalid={isWrong || field.attributes['aria-invalid']}
          aria-describedby={isWrong ? `${field.id}-wrong` : field.attributes['aria-describedby']}
          ref={input}
          type="text"
          autoComplete="off"
          spellCheck={false}
          placeholder={example}
          value={text ?? written(value, hasTime)}
          onChange={(event) => {
            const next = event.target.value;
            setText(next);
            // What cannot be read is kept as it is typed, so that it is never saved as something else.
            field.change(next.trim() === '' ? '' : (parse(next, hasTime, nowIn(zone).day) ?? next), true);
          }}
          onBlur={() => setText(null)}
          onKeyDown={(event) => {
            if (event.key !== 'ArrowDown' || event.altKey === false) return;
            event.preventDefault();
            box.current?.showPopover();
          }}
        />
        <button type="button" className="plain" popoverTarget={id} aria-label={`Choose ${block.label} in a calendar`} aria-haspopup="dialog">
          <MarkOf mark="calendar" />
        </button>
      </div>
      <div
        ref={box}
        id={id}
        popover="auto"
        role="dialog"
        aria-label={block.label}
        className="menu calendar"
        onBeforeToggle={(event) => event.newState === 'open' && place()}
        onToggle={(event) => setOpen(event.newState === 'open')}
        onKeyDown={(event) => {
          if (event.key !== 'Escape') return;
          // Only the calendar closes, and not the dialog around it.
          event.preventDefault();
          event.stopPropagation();
          box.current?.hidePopover();
          input.current?.focus();
        }}
      >
        {open && (
          <Calendar
            value={value}
            zone={zone}
            hasTime={hasTime}
            change={(next, isOver) => {
              field.change(next);
              if (!isOver) return;
              box.current?.hidePopover();
              input.current?.focus();
            }}
          />
        )}
      </div>
    </Labelled>
  );
}

/** @param change Called with whether that is all there is to choose. */
function Calendar({ value, zone, hasTime, change }: { value: string; zone: string | undefined; hasTime: boolean; change: (value: string, isOver: boolean) => void }) {
  const now = nowIn(zone);
  const chosen = read(value);
  const [at, setAt] = useState<Day>(chosen?.day ?? now.day);
  const time = chosen?.time || '00:00';
  const [typed, setTyped] = useState<string | null>(null);
  const grid = useRef<HTMLDivElement>(null);
  const title = useId();
  /** The days are gone through by key only once someone is among them: turning a month leaves the focus at its button. */
  const isWalking = useRef(true);
  useEffect(() => {
    if (isWalking.current) grid.current?.querySelector<HTMLElement>('[tabindex="0"]')?.focus();
    isWalking.current = false;
  }, [at]);
  const choose = (day: Day, clock = time) => change(hasTime ? `${isoOf(day)}T${clock}` : isoOf(day), !hasTime);
  const walk = (event: KeyboardEvent) => {
    const to = {
      ArrowLeft: () => daysAfter(at, -1),
      ArrowRight: () => daysAfter(at, 1),
      ArrowUp: () => daysAfter(at, -7),
      ArrowDown: () => daysAfter(at, 7),
      Home: () => daysAfter(at, -weekdayOf(at)),
      End: () => daysAfter(at, 6 - weekdayOf(at)),
      PageUp: () => monthsAfter(at, event.shiftKey ? -12 : -1),
      PageDown: () => monthsAfter(at, event.shiftKey ? 12 : 1),
    }[event.key];
    if (to === undefined) return;
    event.preventDefault();
    isWalking.current = true;
    setAt(to());
  };
  const first = weekdayOf({ ...at, day: 1 });
  const days = lengthOf(at.year, at.month);
  const weeks = Array.from({ length: 6 }, (_, week) => Array.from({ length: 7 }, (_, day) => week * 7 + day - first + 1));
  const isSame = (one: Day | undefined, other: Day) => one !== undefined && isoOf(one) === isoOf(other);
  return (
    <>
      <div className="month">
        <button type="button" className="plain" aria-label="The month before" onClick={() => setAt(monthsAfter(at, -1))}>
          <MarkOf mark="back" />
        </button>
        <strong id={title} aria-live="polite">
          {MONTH_NAMES[at.month - 1]} {at.year}
        </strong>
        <button type="button" className="plain" aria-label="The month after" onClick={() => setAt(monthsAfter(at, 1))}>
          <MarkOf mark="forward" />
        </button>
      </div>
      <div ref={grid} role="grid" aria-labelledby={title} className="days" onKeyDown={walk}>
        <div role="row">
          {['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'].map((name) => (
            <span key={name} role="columnheader" aria-label={name}>
              {name.slice(0, 2)}
            </span>
          ))}
        </div>
        {weeks.map((week, index) => (
          <div key={index} role="row">
            {week.map((number) => {
              if (number < 1 || number > days) return <span key={number} role="gridcell" />;
              const day = { ...at, day: number };
              const isChosen = isSame(chosen?.day, day);
              return (
                <button
                  key={number}
                  type="button"
                  role="gridcell"
                  tabIndex={number === at.day ? 0 : -1}
                  aria-selected={isChosen}
                  aria-label={`${wordsOf(day)}${isSame(now.day, day) ? ', today' : ''}`}
                  className={isSame(now.day, day) ? 'today' : ''}
                  onClick={() => {
                    setAt(day);
                    choose(day);
                  }}
                >
                  {number}
                </button>
              );
            })}
          </div>
        ))}
      </div>
      <div className="clock">
        {hasTime && (
          <label>
            Time
            <input
              type="text"
              inputMode="numeric"
              className="input"
              autoComplete="off"
              value={typed ?? time}
              onFocus={(event) => event.target.select()}
              onChange={(event) => {
                setTyped(event.target.value);
                const next = timeOf(event.target.value);
                if (next !== null) choose(chosen?.day ?? at, next);
              }}
              onBlur={() => setTyped(null)}
              onKeyDown={(event) => {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                change(value, true);
              }}
            />
          </label>
        )}
        <button
          type="button"
          className="link"
          onClick={() => {
            setAt(now.day);
            choose(now.day, now.time);
          }}
        >
          {hasTime ? 'Now' : 'Today'}
        </button>
        {value !== '' && (
          <button type="button" className="link" onClick={() => change('', true)}>
            Clear
          </button>
        )}
      </div>
    </>
  );
}
