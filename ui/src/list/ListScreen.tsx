import { useEffect, useMemo, type MouseEvent } from 'react';
import { withinPanel } from '../act/doing';
import { go, kept, OPEN, useKept, useQuery, type Kept } from '../address';
import type { Row } from '../protocol';
import { List } from './List';
import { get } from './query';
import type { Look } from './Rows';

/**
 * A resource's own list. What it is set to is its address, so it can be sent
 * to someone, with the row that is open beside it.
 */
export function ListScreen({ path, label, panel }: { path: string; label: string | undefined; panel: string }) {
  const whole = useQuery();
  const at = get(whole, OPEN);
  const query = useMemo(() => {
    const own = new URLSearchParams(whole);
    own.delete(OPEN);
    return own.toString().replaceAll('%5B', '[').replaceAll('%5D', ']').replaceAll('%2C', ',');
  }, [whole]);
  const now = useKept()?.lists?.[''];
  const trail = now?.trail ?? [];
  const address = (next: string, key: string | null): string => {
    const all = [next, key === null ? '' : new URLSearchParams({ [OPEN]: key }).toString()].filter((part) => part !== '').join('&');
    return all === '' ? path : `${path}?${all}`;
  };
  // The lists in the row that was open are not those of the next one.
  const state = (peek: boolean | undefined): Kept => ({ lists: { '': { trail } }, ...(peek === true ? { peek } : {}) });
  /** Another row in the place of one that is open is no step of its own to go back through. */
  const open = (key: string) => go(address(query, key), { replace: at !== null, state: state(at === null || kept().peek) });
  const close = () => {
    if (kept().peek === true) history.back();
    else go(address(query, null), { replace: true, state: state(false) });
  };
  const can = (row: Row): boolean => row.to !== undefined && withinPanel(row.to) === `${path}/${encodeURIComponent(row.key)}`;
  const look: Look = {
    at,
    can,
    open,
    click: (row) => (event: MouseEvent) => {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      if (can(row)) open(row.key);
      else go(withinPanel(row.to ?? ''));
    },
  };
  // Leaving a list for another address of its own closes nothing by itself.
  useEffect(() => {
    if (at === '') close();
  }, [at]);
  return (
    <List
      id="list"
      label={label}
      panel={panel}
      source={`${path}?`}
      place={{ resource: decodeURIComponent(path.split('/')[2] ?? '') }}
      query={query}
      trail={trail}
      look={look}
      path={path}
      closeLook={close}
      set={(next, options = {}) => {
        go(address(next, at), {
          replace: options.replace ?? false,
          state: { ...(at !== null && kept().peek === true && options.replace === true ? { peek: true } : {}), lists: { '': { trail: options.trail ?? [] } } },
        });
      }}
    />
  );
}
