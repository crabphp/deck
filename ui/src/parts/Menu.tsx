import { useId, useRef, type KeyboardEvent, type ReactNode, type RefObject, type ToggleEvent } from 'react';

/**
 * A button and what opens from it. The browser keeps it above everything,
 * and closes it by Escape or a press beside it.
 *
 * @param name What the button is called, where its words alone do not say it.
 * @param toggled Told whether it is open, for what is asked for only then.
 */
export function Menu({ button, className, label, name, opener: given, toggled, children }: { button: ReactNode; className: string; label: string; name?: string; opener?: RefObject<HTMLButtonElement | null>; toggled?: (isOpen: boolean) => void; children: ReactNode }) {
  const id = useId();
  const own = useRef<HTMLButtonElement>(null);
  const opener = given ?? own;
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
    style.top = below ? `${from.bottom + 6}px` : 'auto';
    style.bottom = below ? 'auto' : `${innerHeight - from.top + 6}px`;
  };
  /** The arrows go through what is in it, from the button too. The tab key does so as anywhere. */
  const walk = (event: KeyboardEvent<HTMLElement>) => {
    const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
    const menu = document.getElementById(id);
    if (step === undefined || menu?.matches(':popover-open') !== true) return;
    if (event.target instanceof HTMLInputElement && event.target.type === 'radio' && event.target.name.startsWith('theme')) return;
    event.preventDefault();
    const all = [...menu.querySelectorAll<HTMLElement>('.choice, .choice input')].filter((one) => one.tabIndex >= 0);
    const at = all.indexOf(document.activeElement as HTMLElement);
    all[at === -1 ? (step === 1 ? 0 : all.length - 1) : (at + step + all.length) % all.length]?.focus();
  };
  return (
    <>
      <button ref={opener} type="button" className={className} popoverTarget={id} aria-haspopup="dialog" {...(name === undefined ? {} : { 'aria-label': name })} onKeyDown={walk}>
        {button}
      </button>
      <div id={id} popover="auto" className="menu" role="group" aria-label={label} onBeforeToggle={place} onToggle={(event) => event.target === event.currentTarget && toggled?.(event.newState === 'open')} onKeyDown={walk}>
        {children}
      </div>
    </>
  );
}
