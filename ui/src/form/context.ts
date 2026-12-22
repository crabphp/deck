import { createContext, use } from 'react';
import type { FormView, LiveForm } from './live';

export interface OpenForm {
  form: LiveForm;
  view: FormView;
}

export const FormContext = createContext<OpenForm | null>(null);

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
