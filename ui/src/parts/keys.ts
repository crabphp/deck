export const isMac = /Mac|iPhone|iPad/.test(navigator.platform);
/** What is held down with a letter, as the keyboard has it written. */
export const MOD = isMac ? '⌘' : 'Ctrl';

/** Whether a key is meant for what one is writing in or has open, and not for the screen. */
export const isTaken = (event: KeyboardEvent): boolean => {
  const { target } = event;
  if (event.defaultPrevented || document.querySelector('dialog[open], [popover]:not(#tip):popover-open') !== null) return true;
  return target instanceof Element && target.closest('input:not([type=checkbox], [type=radio]), textarea, select, [contenteditable]') !== null;
};
