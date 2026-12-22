import { useId, useRef, type KeyboardEvent, type ReactNode, type ToggleEvent } from 'react';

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
  /** The arrows go through what is in it, from the button too. The tab key does so as anywhere. */
  const walk = (event: KeyboardEvent<HTMLElement>) => {
    const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
    const menu = document.getElementById(id);
    if (step === undefined || menu?.matches(':popover-open') !== true) return;
    if (event.target instanceof HTMLInputElement && event.target.type === 'radio') return;
    event.preventDefault();
    const all = [...menu.querySelectorAll<HTMLElement>('.choice, .choice input')].filter((one) => one.tabIndex >= 0);
    const at = all.indexOf(document.activeElement as HTMLElement);
    all[at === -1 ? (step === 1 ? 0 : all.length - 1) : (at + step + all.length) % all.length]?.focus();
  };
  return (
    <>
      <button ref={opener} type="button" className={className} popoverTarget={id} onKeyDown={walk}>
        {button}
      </button>
      <div id={id} popover="auto" className="menu" role="group" aria-label={label} onBeforeToggle={place} onKeyDown={walk}>
        {children}
      </div>
    </>
  );
}
