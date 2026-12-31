import { useLayoutEffect, useRef, type ChangeEvent, type ReactNode } from 'react';
import { textOf, useField, useHidden, type Field } from '../form/context';
import { Wrong } from '../form/Form';
import { IconOf } from '../Marks';
import type { DateBlock, DateTimeBlock, MarkdownBlock, RadioBlock, RepeaterBlock, SelectBlock, TextareaBlock, TextInputBlock, ToggleBlock, UploadBlock } from '../protocol';
import { Choose } from './Choose';

export type InputBlock = TextInputBlock | TextareaBlock | MarkdownBlock | SelectBlock | RadioBlock | ToggleBlock | DateBlock | DateTimeBlock | UploadBlock | RepeaterBlock;

/**
 * A field with its label, its help and what is wrong with it.
 *
 * @param isGroup Whether it is several controls: its label then names them all, and belongs to none.
 * @param foot Stands at the end of the line under it, such as how many letters are left.
 */
export function Labelled({ block, field, hint, foot, isGroup = false, children }: { block: InputBlock; field: Field; hint?: string | undefined; foot?: ReactNode; isGroup?: boolean; children: ReactNode }) {
  const { id } = field;
  const label = (
    <>
      {block.label}
      {hint !== undefined && <span className="hint">{hint}</span>}
      {field.required && <span className="hint">Required</span>}
    </>
  );
  const around = {
    className: `field ${field.errors === undefined ? '' : 'is-wrong'}`,
    'data-path': field.path,
    ...(isGroup ? { role: 'group', 'aria-labelledby': `${id}-label`, 'aria-describedby': field.attributes['aria-describedby'] } : {}),
  };
  return (
    <div {...around}>
      {isGroup ? (
        <span id={`${id}-label`} className="label">
          {label}
        </span>
      ) : (
        <label htmlFor={id}>{label}</label>
      )}
      {children}
      <Wrong id={`${id}-wrong`} messages={field.errors} />
      {field.other !== undefined && (
        <button type="button" className="link undo" onClick={field.other.show}>
          {field.other.label}
          <span className="sr-only"> in {block.label}</span>
        </button>
      )}
      {(block.help !== undefined || foot) && (
        <div className="under">
          {block.help !== undefined && <small id={`${id}-help`}>{block.help}</small>}
          {foot}
        </div>
      )}
    </div>
  );
}

/** What may have as many letters as this is a text and no line. */
const LONG = 1000;

/** How many letters there are, once they come near to how many there may be. What is too long is not cut off: that would lose the end of something pasted. */
export function Letters({ text, max }: { text: string; max: number | undefined }) {
  if (max === undefined) return null;
  const count = [...text].length;
  // Of a long text it is always said, and of a line only once it matters.
  if (count < max * 0.8 && max < LONG) return null;
  return (
    <small className={`letters ${count > max ? 'over' : ''}`}>
      <span className="sr-only">Letters: </span>
      {count.toLocaleString('en')} / {max.toLocaleString('en')}
    </small>
  );
}

/**
 * A field that is typed in. When the server writes in it while someone is
 * there, a browser would put the cursor at the end; it stays where it was.
 */
export function useCursor<Element extends HTMLInputElement | HTMLTextAreaElement>(written: number) {
  const ref = useRef<Element>(null);
  const field = ref.current;
  const at = field !== null && field === document.activeElement ? field.selectionStart : null;
  useLayoutEffect(() => {
    if (at !== null) ref.current?.setSelectionRange(at, at);
    // Only what the server wrote moves it back: the person's own keys have moved it already.
  }, [written]);
  return ref;
}

/** What a phone's keyboard and a browser should know of what is typed. An address is checked by the server, not by the browser. */
const TYPES = {
  email: { type: 'text', inputMode: 'email', autoCapitalize: 'none', spellCheck: false },
  url: { type: 'text', inputMode: 'url', autoCapitalize: 'none', spellCheck: false },
  number: { type: 'text', inputMode: 'decimal' },
  text: { type: 'text' },
} as const;

export function TextInput({ block }: { block: TextInputBlock }) {
  const field = useField(block);
  const ref = useCursor<HTMLInputElement>(field.written);
  if (useHidden(block.id)) return null;
  const text = textOf(field.value);
  return (
    <Labelled block={block} field={field} foot={<Letters text={text} max={block.max} />}>
      <input
        {...field.attributes}
        {...TYPES[block.type ?? 'text']}
        ref={ref}
        className="input"
        autoComplete="off"
        placeholder={block.placeholder}
        value={text}
        onChange={(event) => field.change(event.target.value, true)}
      />
    </Labelled>
  );
}

export function Textarea({ block }: { block: TextareaBlock }) {
  const field = useField(block);
  const ref = useCursor<HTMLTextAreaElement>(field.written);
  if (useHidden(block.id)) return null;
  const text = textOf(field.value);
  return (
    <Labelled block={block} field={field} foot={<Letters text={text} max={block.max} />}>
      <textarea {...field.attributes} ref={ref} className="input" placeholder={block.placeholder} value={text} onChange={(event) => field.change(event.target.value, true)} />
    </Labelled>
  );
}

export function Select({ block }: { block: SelectBlock }) {
  const field = useField(block);
  if (useHidden(block.id)) return null;
  if (block.many === true || block.search === true) return <Choose block={block} field={field} />;
  const options = block.options ?? field.offered;
  return (
    <Labelled block={block} field={field}>
      <select
        {...field.attributes}
        className="input"
        // Shown at once by a switch, before the server has said what it offers.
        disabled={options === undefined}
        value={textOf(field.value)}
        onChange={(event: ChangeEvent<HTMLSelectElement>) => field.change(event.target.value)}
      >
        <option value="">{options === undefined ? 'Loading…' : (block.placeholder ?? '—')}</option>
        {options?.map((option) => (
          <option key={option.value} value={option.value}>
            {option.label}
          </option>
        ))}
      </select>
    </Labelled>
  );
}

export function Radio({ block }: { block: RadioBlock }) {
  const field = useField(block);
  if (useHidden(block.id)) return null;
  return (
    <Labelled block={block} field={field} isGroup>
      <div className={`radios ${block.inline === true ? 'beside-each-other' : ''} ${block.cards === true ? 'boxed-choices' : ''}`}>
        {block.options.map((option, index) => (
          <label key={option.value} className="check">
            <input
              type="radio"
              className="tick round"
              id={index === 0 ? field.id : undefined}
              name={field.id}
              value={option.value}
              checked={field.value === option.value}
              aria-invalid={field.attributes['aria-invalid']}
              onChange={() => field.change(option.value)}
            />
            <span className="chosen-by">
              {option.icon !== undefined && <IconOf name={option.icon} className={option.ink === undefined ? '' : `ink-${option.ink}`} />}
              <span>{option.label}</span>
              {option.text !== undefined && <small>{option.text}</small>}
            </span>
          </label>
        ))}
      </div>
    </Labelled>
  );
}

export function Toggle({ block }: { block: ToggleBlock }) {
  const field = useField(block);
  if (useHidden(block.id)) return null;
  return (
    <div className="field switched" data-path={field.path}>
      <label className="check">
        <input {...field.attributes} className="switch" type="checkbox" role="switch" checked={field.value === true} onChange={(event) => field.change(event.target.checked)} />
        <span>{block.label}</span>
      </label>
      <Wrong id={`${field.id}-wrong`} messages={field.errors} />
      {block.help !== undefined && <small id={`${field.id}-help`}>{block.help}</small>}
    </div>
  );
}
