import { useEffect, useRef } from 'react';

/**
 * Shows what stands in data-tip beside whatever is pointed at or stood on.
 * There is one for the whole page, above everything, so that no scrolling
 * part cuts it off. It is only for the eye: the words are in the value too.
 */
export function Tips() {
  const tip = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const box = tip.current;
    if (box === null) return;
    let shown: Element | null = null;
    const hide = () => {
      if (shown === null) return;
      shown = null;
      box.hidePopover();
    };
    const show = (event: Event) => {
      const target = event.target instanceof Element ? event.target : null;
      const cut = target?.closest<HTMLElement>('[data-cut]');
      // What is cut off is seen whole by whoever points at it.
      const isCut = cut !== null && cut !== undefined && [cut, ...cut.querySelectorAll<HTMLElement>('.words, .open, small')].some((one) => one.scrollWidth > one.clientWidth + 1 && getComputedStyle(one).overflow !== 'visible');
      const on = target?.closest('[data-tip]') ?? (event.type === 'focusin' ? target?.querySelector(':scope > [data-tip]') : null) ?? (isCut ? cut : null) ?? null;
      if (on === shown) return;
      hide();
      if (on === null) return;
      box.textContent = on.getAttribute('data-tip') ?? (on as HTMLElement).innerText.replace(/\n+/g, '\n');
      box.showPopover();
      shown = on;
      const at = on.getBoundingClientRect();
      const { width, height } = box.getBoundingClientRect();
      const left = Math.min(Math.max(12, at.left + at.width / 2 - width / 2), document.documentElement.clientWidth - width - 12);
      const top = at.top - height - 7 < 8 ? at.bottom + 7 : at.top - height - 7;
      box.style.left = `${left}px`;
      box.style.top = `${top}px`;
    };
    const byKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') hide();
    };
    document.addEventListener('pointerover', show);
    document.addEventListener('focusin', show);
    document.addEventListener('focusout', hide);
    document.addEventListener('keydown', byKey);
    // A menu that hangs from a button would stay where it was while that is scrolled away.
    const scrolled = (event: Event) => {
      hide();
      for (const menu of document.querySelectorAll<HTMLElement>('.menu:popover-open')) if (event.target instanceof Node && !menu.contains(event.target)) menu.hidePopover();
    };
    document.addEventListener('scroll', scrolled, { capture: true, passive: true });
    return () => {
      document.removeEventListener('pointerover', show);
      document.removeEventListener('focusin', show);
      document.removeEventListener('focusout', hide);
      document.removeEventListener('keydown', byKey);
      document.removeEventListener('scroll', scrolled, { capture: true });
    };
  }, []);
  return <div id="tip" ref={tip} popover="manual" aria-hidden="true" />;
}
