/** What was said about something that was done. It outlives the screen it was done on. */
export interface Told {
  id: number;
  text: string;
  tone: 'good' | 'bad';
  /** Rows it did not work for, and why. */
  failed?: { who: string; message: string }[];
}

let all: Told[] = [];
let count = 0;
const listeners = new Set<() => void>();
const show = (next: Told[]) => {
  all = next;
  listeners.forEach((listener) => listener());
};

export const told = {
  subscribe: (listener: () => void): (() => void) => {
    listeners.add(listener);
    return () => listeners.delete(listener);
  },
  snapshot: (): Told[] => all,
};

/** At most three are seen at once: more would hide the page. */
export function tell(text: string, tone: Told['tone'] = 'good', failed?: Told['failed']): void {
  show([...all, { id: ++count, text, tone, ...(failed === undefined || failed.length === 0 ? {} : { failed }) }].slice(-3));
}
export const untell = (id: number): void => show(all.filter((one) => one.id !== id));
export const untellAll = (): void => show([]);
