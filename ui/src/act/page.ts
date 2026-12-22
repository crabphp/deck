import { createContext, use } from 'react';
import type { Target } from './doing';

/** The row whose page this is. What stands in the page is done to it. */
export const PageContext = createContext<Target[]>([]);
export const usePageTargets = (): Target[] => use(PageContext);
