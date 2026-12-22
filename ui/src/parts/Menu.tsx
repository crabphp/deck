import { useId, useRef, type ReactNode, type ToggleEvent } from 'react';

/**
 * A button and what opens from it. The browser keeps it above everything,
 * and closes it by Escape or a press beside it.
 */
export function Menu({ button, className, label, children }: { button: ReactNode; className: string; label: string; children: ReactNode }) {
  const id = useId();
  const opener = useRef<HTMLButtonElement>(null);
  const place = (event: ToggleEvent<HTMLDivElement>) => {
    if (event.newState !== 'open' || opener.current === null) return;
    const from = opener.current.getBoundingClientRect();
    const { style } = event.currentTarget;
    const width = document.documentElement.clientWidth;
    const below = innerHeight - from.bottom > 260;
    // It hangs from the button's nearer edge, so that it opens to where there is room.
    const start = from.left < width - from.right;
    style.left = start ? `${Math.max(12, from.left)}px` : 'auto';
    style.right = start ? 'auto' : `${Math.max(12, width - from.right)}px`;
    style.position = below ? 'absolute' : 'fixed';
    style.top = below ? `${from.bottom + scrollY + 6}px` : 'auto';
    style.bottom = below ? 'auto' : `${innerHeight - from.top + 6}px`;
  };
  return (
    <>
      <button ref={opener} type="button" className={className} popoverTarget={id}>
        {button}
      </button>
      <div id={id} popover="auto" className="menu" role="group" aria-label={label} onBeforeToggle={place}>
        {children}
      </div>
    </>
  );
}
