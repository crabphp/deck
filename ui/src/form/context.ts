import { createContext, use } from 'react';
import type { Block, FieldValue, File, Option } from '../protocol';
import type { FormView, LiveForm } from './live';

export interface OpenForm {
  form: LiveForm;
  view: FormView;
}

export const FormContext = createContext<OpenForm | null>(null);

/** The row of a repeater that fields stand in. */
export interface InRow {
  repeater: string;
  /** Its place among the rows now, as the server counts them. */
  index: number;
  /** What it keeps while others come and go. */
  number: number;
  values: Record<string, FieldValue>;
}
export const RowContext = createContext<InRow | null>(null);

export function useForm(): OpenForm {
  const open = use(FormContext);
  if (open === null) throw new Error('A field stands in a form.');
  return open;
}

/** Whether a block has gone from the form for now. Outside a form nothing comes and goes. */
export function useHidden(id: string | undefined): boolean {
  const open = use(FormContext);
  return id !== undefined && open !== null && open.view.state.hidden.includes(id);
}

export interface Field {
  id: string;
  /** What the server calls it: "sha1", or "releases.sha1" for that of every row. */
  name: string;
  /** Where its errors are: "sha1", or "releases.0.sha1". */
  path: string;
  value: FieldValue | undefined;
  change: (value: FieldValue, typed?: boolean) => void;
  arrived: (file: File) => void;
  /** How often the server wrote in it. */
  written: number;
  offered: Option[] | undefined;
  required: boolean;
  errors: string[] | undefined;
  /** Someone else changed it too: what the button says that shows the other of the two, and does it. */
  other: { label: string; show: () => void } | undefined;
  /** What a control needs to be named, described and found. */
  attributes: {
    id: string;
    name: string;
    'aria-required': boolean;
    'aria-invalid': true | undefined;
    'aria-describedby': string | undefined;
  };
}

/** What every field needs of the form it is in, be it on its own or in a row of a repeater. */
export function useField(block: Extract<Block, { live?: boolean }>): Field {
  const { form, view } = useForm();
  const row = use(RowContext);
  const { name: own, help } = block;
  const name = row === null ? own : `${row.repeater}.${own}`;
  const path = row === null ? own : `${row.repeater}.${row.index}.${own}`;
  const id = `field-${row === null ? own : `${row.repeater}-${row.number}-${own}`}`;
  const errors = view.errors[path];
  const required = view.state.required.includes(name);
  const isBoth = row === null && own in view.theirs;
  return {
    id,
    name,
    path,
    value: row === null ? view.values[own] : row.values[own],
    change: (value, typed = false) => (row === null ? form.change(own, value, typed) : form.changeIn(row.repeater, row.index, own, value, typed)),
    arrived: (file) => form.arrived(file, row === null ? { name: own } : { name: row.repeater, row: row.number, inside: own }),
    written: view.written[row === null ? own : row.repeater] ?? 0,
    offered: view.state.options[name],
    required,
    errors,
    other: isBoth ? { label: own in view.mine ? 'Show mine again' : 'Show theirs', show: () => form.swap(own) } : undefined,
    attributes: {
      id,
      name: path,
      'aria-required': required,
      'aria-invalid': errors === undefined ? undefined : true,
      'aria-describedby': [errors === undefined ? '' : `${id}-wrong`, help === undefined ? '' : `${id}-help`].filter(Boolean).join(' ') || undefined,
    },
  };
}

export const textOf = (value: FieldValue | undefined): string => (typeof value === 'string' ? value : '');
/** A list of values or of ids. */
export const listOf = (value: FieldValue | undefined): string[] => (Array.isArray(value) ? value.filter((one) => typeof one === 'string') : []);
