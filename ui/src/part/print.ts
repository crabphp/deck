/** Paper shows all of a page at once, and its parts are asked for only as they are seen. */
const ALL = 'deck:all-parts';
const PATIENCE = 20_000;

export function onAll(ask: () => void): () => void {
  window.addEventListener(ALL, ask);
  return () => window.removeEventListener(ALL, ask);
}

const isComing = (): boolean => document.querySelector('.part > [aria-busy="true"], .part > .list .waiting') !== null;

/**
 * Prints a page by the keys for it once all of its parts are there. From the
 * browser's own menu it cannot be held back: then the parts that are missing
 * are asked for, and are there when it is printed again.
 */
export function followPrinting(): () => void {
  const askAll = () => window.dispatchEvent(new Event(ALL));
  let isWaiting = false;
  const keys = (event: KeyboardEvent) => {
    if (!(event.ctrlKey || event.metaKey) || event.shiftKey || event.altKey || event.key.toLowerCase() !== 'p' || !isComing()) return;
    event.preventDefault();
    if (isWaiting) return;
    isWaiting = true;
    askAll();
    const until = Date.now() + PATIENCE;
    const look = () => {
      if (isComing() && Date.now() < until) {
        setTimeout(look, 100);
        return;
      }
      isWaiting = false;
      // What came last is drawn first.
      requestAnimationFrame(() => setTimeout(() => window.print(), 50));
    };
    setTimeout(look, 100);
  };
  window.addEventListener('beforeprint', askAll);
  document.addEventListener('keydown', keys);
  return () => {
    window.removeEventListener('beforeprint', askAll);
    document.removeEventListener('keydown', keys);
  };
}
