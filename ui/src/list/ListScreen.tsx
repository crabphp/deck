import { go, useKept, useQuery } from '../address';
import { List } from './List';

/** A resource's own list. What it is set to is its address, so it can be sent to someone. */
export function ListScreen({ path, label, panel }: { path: string; label: string | undefined; panel: string }) {
  const query = useQuery();
  const trail = useKept()?.lists?.['']?.trail ?? [];
  return (
    <List
      id="list"
      label={label}
      panel={panel}
      source={`${path}?`}
      place={{ resource: decodeURIComponent(path.split('/')[2] ?? '') }}
      query={query}
      trail={trail}
      set={(next, options = {}) => {
        go(next === '' ? path : `${path}?${next}`, {
          replace: options.replace ?? false,
          state: { lists: { '': { trail: options.trail ?? [] } } },
        });
      }}
    />
  );
}
