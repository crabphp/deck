import { useEffect, useRef, useState } from 'react';
import { MarkOf } from '../Marks';

const PAUSE = 250;

/**
 * @param down Goes on to what was found.
 * @param change Called with `isMore` when it goes on from what was typed just before: a word is one step to go back over, not one for each pause in it.
 */
export function Search({ value, placeholder, name, hint, change, down }: { value: string; placeholder: string; name: string; hint: boolean; change: (text: string, isMore: boolean) => void; down?: () => void }) {
  const [text, setText] = useState(value);
  const field = useRef<HTMLInputElement>(null);
  const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
  /** What was asked for last from here, so that its coming back is not taken for a change from elsewhere. */
  const asked = useRef(value);
  const isTyping = useRef(false);
  // What is asked may have changed while the pause went by: a filter that was set meanwhile stays.
  const latest = useRef(change);
  latest.current = change;
  useEffect(() => {
    if (value === asked.current) return;
    clearTimeout(timer.current);
    asked.current = value;
    isTyping.current = false;
    setText(value);
  }, [value]);
  useEffect(() => () => clearTimeout(timer.current), []);
  const send = (words: string) => {
    clearTimeout(timer.current);
    const next = words.trim();
    if (next === asked.current) return;
    const isMore = isTyping.current;
    asked.current = next;
    isTyping.current = true;
    latest.current(next, isMore);
  };
  return (
    <div className="search" role="search">
      <MarkOf mark="search" />
      <input
        ref={field}
        type="search"
        className="input"
        value={text}
        placeholder={placeholder}
        aria-label={`Search ${name}`}
        autoComplete="off"
        spellCheck={false}
        enterKeyHint="search"
        onChange={(event) => {
          const next = event.target.value;
          setText(next);
          clearTimeout(timer.current);
          timer.current = setTimeout(() => send(next), PAUSE);
        }}
        onKeyDown={(event) => {
          if (event.nativeEvent.isComposing) return;
          if (event.key === 'Enter') send(text);
          if (event.key === 'ArrowDown' && down !== undefined) {
            event.preventDefault();
            down();
          }
          if (event.key === 'Escape' && text === '') event.currentTarget.blur();
          if (event.key === 'Escape' && text !== '') {
            event.preventDefault();
            setText('');
            send('');
          }
        }}
        onBlur={() => {
          isTyping.current = false;
        }}
      />
      {text !== '' ? (
        <button
          type="button"
          className="plain"
          aria-label="Clear the search"
          onClick={() => {
            setText('');
            send('');
            field.current?.focus();
          }}
        >
          <MarkOf mark="close" />
        </button>
      ) : (
        hint && <kbd aria-hidden="true">/</kbd>
      )}
    </div>
  );
}
