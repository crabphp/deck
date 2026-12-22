import { useLayoutEffect, useRef, type ChangeEvent, type ReactNode } from 'react';
import { useForm, useHidden } from '../form/context';
import type { DateTimeBlock, SelectBlock, TextareaBlock, TextInputBlock, ToggleBlock } from '../protocol';

type Field = TextInputBlock | TextareaBlock | SelectBlock | ToggleBlock | DateTimeBlock;

/** What every field of the form needs: its value, and how it is named and described. */
function useField(block: Field) {
  const { form, view } = useForm();
  const id = `field-${block.name}`;
  const value = view.values[block.name];
  return {
    value: typeof value === 'string' ? value : '',
    on: value === true,
    change: (next: string | boolean, typed = false) => form.change(block.name, next, typed),
    written: view.written[block.name] ?? 0,
    offered: view.state.options[block.name],
    required: view.state.required.includes(block.name),
    attributes: {
      id,
      className: 'input',
      name: block.name,
      'aria-required': view.state.required.includes(block.name),
      'aria-describedby': block.help === undefined ? undefined : `${id}-help`,
    },
  };
}

function Labelled({ block, required, hint, children }: { block: Field; required: boolean; hint?: string; children: ReactNode }) {
  const id = `field-${block.name}`;
  return (
    <div className="field">
      <label htmlFor={id}>
        {block.label}
        {hint !== undefined && <span className="hint">{hint}</span>}
        {required && <span className="hint">Required</span>}
      </label>
      {children}
      {block.help !== undefined && <small id={`${id}-help`}>{block.help}</small>}
    </div>
  );
}

/**
 * A field that is typed in. When the server writes in it while someone is
 * there, a browser would put the cursor at the end; it stays where it was.
 */
function useCursor<Element extends HTMLInputElement | HTMLTextAreaElement>(written: number) {
  const ref = useRef<Element>(null);
  const field = ref.current;
  const at = field !== null && field === document.activeElement ? field.selectionStart : null;
  useLayoutEffect(() => {
    if (at !== null) ref.current?.setSelectionRange(at, at);
    // Only what the server wrote moves it back: the person's own keys have moved it already.
  }, [written]);
  return ref;
}

export function TextInput({ block }: { block: TextInputBlock }) {
  const field = useField(block);
  const ref = useCursor<HTMLInputElement>(field.written);
  if (useHidden(block.id)) return null;
  return (
    <Labelled block={block} required={field.required}>
      <input
        {...field.attributes}
        ref={ref}
        type="text"
        autoComplete="off"
        placeholder={block.placeholder}
        value={field.value}
        onChange={(event) => field.change(event.target.value, true)}
      />
    </Labelled>
  );
}

export function Textarea({ block }: { block: TextareaBlock }) {
  const field = useField(block);
  const ref = useCursor<HTMLTextAreaElement>(field.written);
  if (useHidden(block.id)) return null;
  return (
    <Labelled block={block} required={field.required}>
      <textarea
        {...field.attributes}
        ref={ref}
        placeholder={block.placeholder}
        value={field.value}
        onChange={(event) => field.change(event.target.value, true)}
      />
    </Labelled>
  );
}

export function Select({ block }: { block: SelectBlock }) {
  const field = useField(block);
  if (useHidden(block.id)) return null;
  const options = block.options ?? field.offered;
  return (
    <Labelled block={block} required={field.required}>
      <select
        {...field.attributes}
        // Shown at once by a switch, before the server has said what it offers.
        disabled={options === undefined}
        value={field.value}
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

export function Toggle({ block }: { block: ToggleBlock }) {
  const field = useField(block);
  if (useHidden(block.id)) return null;
  return (
    <div className="field">
      <label className="check">
        <input
          {...field.attributes}
          className="switch"
          type="checkbox"
          role="switch"
          checked={field.on}
          onChange={(event) => field.change(event.target.checked)}
        />
        <span>{block.label}</span>
      </label>
      {block.help !== undefined && <small id={`field-${block.name}-help`}>{block.help}</small>}
    </div>
  );
}

export function DateTime({ block }: { block: DateTimeBlock }) {
  const field = useField(block);
  if (useHidden(block.id)) return null;
  return (
    <Labelled block={block} required={field.required} hint={block.zone}>
      <input
        {...field.attributes}
        type="datetime-local"
        value={field.value}
        onChange={(event) => field.change(event.target.value, true)}
      />
    </Labelled>
  );
}
