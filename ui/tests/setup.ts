import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';

(globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;

let before: Root | undefined;

/** Draws into a page of its own, and gives where it was drawn. */
export async function draw(what: ReactNode): Promise<HTMLElement> {
  await act(async () => before?.unmount());
  document.body.replaceChildren();
  const place = document.body.appendChild(document.createElement('div'));
  const root = (before = createRoot(place));
  await act(async () => root.render(what));
  return place;
}

/** Types as a person does: the browser changes the field first, and then says so. */
export async function type(field: Element | null, value: string): Promise<void> {
  if (field === null) throw new Error('There is no such field.');
  const kind = field instanceof HTMLSelectElement ? HTMLSelectElement : field instanceof HTMLTextAreaElement ? HTMLTextAreaElement : HTMLInputElement;
  await act(async () => {
    Object.getOwnPropertyDescriptor(kind.prototype, 'value')?.set?.call(field, value);
    field.dispatchEvent(new Event(field instanceof HTMLSelectElement ? 'change' : 'input', { bubbles: true }));
  });
}

/** What the page's own browser has and jsdom has not. A part that waits to be seen waits until a test says it is. */
class Watch {
  static readonly all: Watch[] = [];
  constructor(private readonly see: (entries: { isIntersecting: boolean }[]) => void) {
    Watch.all.push(this);
  }
  observe() {}
  disconnect() {
    Watch.all.splice(Watch.all.indexOf(this), 1);
  }
  static seen = () => act(async () => [...Watch.all].forEach((watch) => watch.see([{ isIntersecting: true }])));
}
class Resize {
  observe() {}
  disconnect() {}
}
Object.assign(globalThis, { IntersectionObserver: Watch, ResizeObserver: Resize });
window.matchMedia ??= (() => ({ matches: false, addEventListener() {}, removeEventListener() {} })) as unknown as typeof matchMedia;
document.head.append(Object.assign(document.createElement('base'), { href: '/' }));
window.scrollTo = () => {};
Element.prototype.checkVisibility ??= () => true;
HTMLDialogElement.prototype.close = function () {
  this.removeAttribute('open');
};
HTMLDialogElement.prototype.showModal = function () {
  this.setAttribute('open', '');
};
HTMLElement.prototype.showPopover ??= () => {};
HTMLElement.prototype.hidePopover ??= () => {};
// Some browsers give a promise for it, which must be nobody's to call.
Element.prototype.scrollIntoView = (() => Promise.resolve()) as unknown as () => void;
/** The parts of the page have come into view. */
export const comeIntoView = Watch.seen;
