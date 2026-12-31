import { useEffect, useId, useLayoutEffect, useRef, useSyncExternalStore, type ReactNode } from 'react';
import { MarkOf } from '../Marks';
import { isEnded, subscribe } from '../session';

/**
 * Something that has to be answered before one goes on. The browser keeps
 * the focus inside it, and gives it back to whatever opened it.
 *
 * @param close Asked for by Escape, the cross and a press beside it. It is for the opener to say whether that may be.
 * @param ready Changes once what it holds has come: then the focus goes into it.
 */
export function Dialog({ title, text, wide = false, className = '', ready = true, close, children }: { title: string; text?: string | undefined; wide?: boolean; className?: string; ready?: boolean; close: () => void; children: ReactNode }) {
  const box = useRef<HTMLDialogElement>(null);
  const id = useId();
  // Open it would hold the focus also while it is not seen, and nobody could sign in again.
  const isOut = useSyncExternalStore(subscribe, isEnded);
  useLayoutEffect(() => {
    if (isOut) return;
    const dialog = box.current;
    const opener = document.activeElement;
    dialog?.showModal();
    return () => {
      dialog?.close();
      // A menu closes as a dialog opens over it, and then only the menu's own button can take the focus back.
      if (opener instanceof HTMLElement && !opener.checkVisibility()) {
        const menu = opener.closest('[popover]');
        document.querySelector<HTMLElement>(`[popovertarget="${menu?.id}"]`)?.focus({ preventScroll: true });
      }
    };
  }, [isOut]);
  useEffect(() => {
    if (!ready) return;
    const dialog = box.current;
    const first =
      dialog?.querySelector<HTMLElement>('[data-first]') ??
      dialog?.querySelector<HTMLElement>('.inside :is(input:not([type=file]), textarea, select):not(:disabled)') ??
      dialog?.querySelector<HTMLElement>('.answers .button');
    first?.focus();
  }, [ready]);
  /** A press that began inside, such as marking words, and ended beside it is no wish to leave. */
  const pressed = useRef(false);
  return (
    <dialog
      ref={box}
      className={`dialog ${wide ? 'wide' : ''} ${className}`}
      aria-labelledby={id}
      aria-describedby={text === undefined ? undefined : `${id}-text`}
      onCancel={(event) => {
        // A file's own window says "cancel" as well, and that rises to here.
        if (event.target !== event.currentTarget) return;
        event.preventDefault();
        close();
      }}
      onKeyDown={(event) => {
        if (event.key !== 'Escape' || event.defaultPrevented || event.nativeEvent.isComposing) return;
        // A browser closes a dialog at the second Escape whatever the first was answered, so it is never asked.
        event.preventDefault();
        event.stopPropagation();
        close();
      }}
      onPointerDown={(event) => (pressed.current = event.target === box.current)}
      onClick={(event) => {
        if (event.target === box.current && pressed.current) close();
      }}
    >
      <div className="inside">
        <div className="head">
          <h2 id={id}>{title}</h2>
          <button type="button" className="plain" aria-label="Close" onClick={close}>
            <MarkOf mark="close" />
          </button>
        </div>
        {text !== undefined && (
          <p id={`${id}-text`} className="text">
            {text}
          </p>
        )}
        {children}
      </div>
    </dialog>
  );
}

/** A question with two answers. The one that loses something is not where the focus starts. */
export function Question({ title, text, yes, no, red = false, answer }: { title: string; text?: string; yes: string; no: string; red?: boolean; answer: (isYes: boolean) => void }) {
  return (
    <Dialog title={title} text={text} close={() => answer(false)}>
      <div className="answers">
        <button type="button" className={`button ${red ? 'danger' : 'main'}`} onClick={() => answer(true)}>
          {yes}
        </button>
        <button type="button" className="button" data-first onClick={() => answer(false)}>
          {no}
        </button>
      </div>
    </Dialog>
  );
}
