import { useSyncExternalStore } from 'react';

const small = matchMedia('(max-width: 640px)');

/** Whether the window has little room beside a heading. */
export const useNarrow = (): boolean =>
  useSyncExternalStore(
    (listener) => {
      small.addEventListener('change', listener);
      return () => small.removeEventListener('change', listener);
    },
    () => small.matches,
  );
