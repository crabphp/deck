import { useEffect, useId, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { addressOf, isElsewhere, withinPanel } from './act/doing';
import { go } from './address';
import { useAnswer } from './answer';
import { IconOf, Icons, MarkOf, type Own } from './Marks';
import { Dialog } from './parts/Dialog';
import type { Found, FoundGroup, FoundRow, Panel } from './protocol';

export interface Command {
  label: string;
  mark: Own;
  run: () => void;
}

interface Choice {
  id: string;
  icon: ReactNode;
  label: string;
  text?: string | undefined;
  run: () => void;
}

const PAUSE = 180;
const has = (label: string, words: string): boolean => words.split(/\s+/).every((word) => label.toLowerCase().includes(word));

/** Opens what was found: a row of a list beside that list, and anything else where it is. */
function open(to: string, row: FoundRow): void {
  const [at] = (row.to ?? '').split(/[?#]/);
  if (row.to === undefined) return;
  if (isElsewhere(row.to)) location.assign(addressOf(row.to));
  else if (at === `${to}/${encodeURIComponent(row.key)}`) go(`${to}?${new URLSearchParams({ open: row.key })}`);
  else go(withinPanel(row.to));
}

/**
 * Goes to anything by a few letters of its name: a row of any list this
 * person may see, a screen, or something to do. The server finds the rows,
 * as each list's own search does, so nobody finds what they may not see.
 */
export function Palette({ panel, commands, close }: { panel: Panel; commands: Command[]; close: () => void }) {
  const id = useId();
  const [text, setText] = useState('');
  const [asked, ask] = useState('');
  const [at, setAt] = useState(0);
  const list = useRef<HTMLDivElement>(null);
  const words = text.trim().toLowerCase();
  useEffect(() => {
    const timer = setTimeout(() => ask(words), PAUSE);
    return () => clearTimeout(timer);
  }, [words]);
  const { answer, busy, error, old, again } = useAnswer<Found>(asked.length < 2 ? null : `/search?${new URLSearchParams({ q: asked })}`);
  const isLooking = words.length >= 2 && (asked !== words || busy);
  // What is called so comes before what only mentions it.
  const isCalled = ({ rows }: FoundGroup) => rows.some(({ title }) => title.toLowerCase().includes(words));
  const found = words.length < 2 || old ? [] : (answer?.groups ?? []).toSorted((one, other) => Number(isCalled(other)) - Number(isCalled(one)));
  const groups: { label: string; choices: Choice[] }[] = found.map(({ label, to, mark, rows, more }) => ({
    label,
    choices: [
      ...rows.map((row) => ({
        id: `${to} ${row.key}`,
        icon: row.picture !== undefined ? <img src={row.picture} alt="" /> : mark === undefined ? <MarkOf mark="dot" /> : <IconOf name={mark} />,
        label: row.title,
        text: row.text,
        run: () => open(to, row),
      })),
      ...(more === true ? [{ id: `${to} more`, icon: <MarkOf mark="search" />, label: `Show all in ${label}`, run: () => go(`${to}?${new URLSearchParams({ q: asked })}`) }] : []),
    ],
  }));
  const screens: Choice[] = panel.menu.flatMap(({ label, to, mark, new: isNew }) => [
    { id: to, icon: mark === undefined ? <MarkOf mark="dot" /> : <IconOf name={mark} />, label, run: () => go(to) },
    ...(isNew === undefined ? [] : [{ id: `${to}/new`, icon: <MarkOf mark="plus" />, label: isNew, run: () => go(`${to}/new`) }]),
  ]);
  const others = [...screens, ...commands.map(({ label, mark, run }) => ({ id: label, icon: <MarkOf mark={mark} />, label, run }))].filter(({ label }) => has(label, words));
  if (others.length > 0) groups.push({ label: words === '' ? 'Go to' : 'Screens and commands', choices: others });
  const all = groups.flatMap(({ choices }) => choices);
  const active = Math.min(at, all.length - 1);
  useEffect(() => setAt(0), [words]);
  useEffect(() => {
    // A browser may give something back for this, which is nothing to clean up with.
    list.current?.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' });
  }, [active]);
  const run = (choice: Choice | undefined) => {
    if (choice === undefined) return;
    close();
    choice.run();
  };
  const keys = (event: KeyboardEvent) => {
    if (event.nativeEvent.isComposing) return;
    const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
    if (step !== undefined && all.length > 0) setAt((active + step + all.length) % all.length);
    else if (event.key === 'Enter') run(all[active]);
    else return;
    event.preventDefault();
  };
  let index = -1;
  return (
    <Dialog title="Search everything" className="palette" close={close}>
      <div className="q">
        <MarkOf mark="search" />
        <input
          data-first
          type="text"
          role="combobox"
          aria-expanded="true"
          aria-controls={`${id}-list`}
          aria-autocomplete="list"
          aria-activedescendant={active >= 0 ? `${id}-${active}` : undefined}
          aria-label="Search everything"
          placeholder="Search rows, screens and commands"
          autoComplete="off"
          spellCheck={false}
          enterKeyHint="go"
          value={text}
          onChange={(event) => setText(event.target.value)}
          onKeyDown={keys}
        />
        {isLooking && <span className="spin" />}
        <button type="button" className="plain" aria-label="Close" onClick={close}>
          <MarkOf mark="close" />
        </button>
      </div>
      <Icons icons={answer?.icons}>
        <div ref={list} id={`${id}-list`} className="results" role="listbox" aria-label="What was found">
          {groups.map(({ label, choices }) => (
            <div key={label} role="group" aria-label={label}>
              <h3 aria-hidden="true">{label}</h3>
              {choices.map((choice) => {
                const place = ++index;
                return (
                  <div key={choice.id} id={`${id}-${place}`} role="option" aria-selected={place === active} className="result" onPointerMove={() => place === active || setAt(place)} onClick={() => run(choice)}>
                    {choice.icon}
                    <span className="words">
                      <Marked text={choice.label} words={words} />
                      {choice.text !== undefined && (
                        <small>
                          <Marked text={choice.text} words={words} />
                        </small>
                      )}
                    </span>
                  </div>
                );
              })}
            </div>
          ))}
          {all.length === 0 && !isLooking && error === null && (
            <div className="trouble">
              <MarkOf mark="search" />
              <strong>Nothing found</strong>
              <p>Try other words, or fewer of them.</p>
            </div>
          )}
          {error !== null && words.length >= 2 && (
            <p className="note red" role="alert">
              {error.message}{' '}
              <button type="button" className="link" onClick={() => again()}>
                Try again
              </button>
            </p>
          )}
        </div>
      </Icons>
      <span className="sr-only" role="status">
        {isLooking ? '' : `${all.length} found`}
      </span>
      <footer aria-hidden="true">
        <span>
          <kbd>↑</kbd>
          <kbd>↓</kbd> Move
        </span>
        <span>
          <kbd>Enter</kbd> Open
        </span>
        <span>
          <kbd>Esc</kbd> Close
        </span>
      </footer>
    </Dialog>
  );
}

/** The words with what was looked for brought out. */
function Marked({ text, words }: { text: string; words: string }) {
  const at = words === '' ? -1 : text.toLowerCase().indexOf(words);
  if (at < 0) return text;
  return (
    <>
      {text.slice(0, at)}
      <mark>{text.slice(at, at + words.length)}</mark>
      {text.slice(at + words.length)}
    </>
  );
}
