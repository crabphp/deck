import { useSyncExternalStore } from 'react';

function watch(query: string): () => boolean {
  const media = matchMedia(query);
  const subscribe = (listener: () => void) => {
    media.addEventListener('change', listener);
    return () => media.removeEventListener('change', listener);
  };
  return () => useSyncExternalStore(subscribe, () => media.matches);
}

/** Whether the window has little room beside a heading. */
export const useNarrow = watch('(max-width: 640px)');

/** Whether the panel is laid out for a phone: the menu at the bottom, and one thing at a time. */
export const usePhone = watch('(max-width: 760px)');

/** Whether a row can be open beside its list, and not only over it. */
export const useWide = watch('(min-width: 1240px)');
