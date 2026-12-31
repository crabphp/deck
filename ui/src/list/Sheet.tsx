import type { Place } from '../act/doing';
import { MarkOf } from '../Marks';
import { Dialog } from '../parts/Dialog';
import type { Column, Filter, List } from '../protocol';
import { Boxes, SortBoxes } from './Filters';

interface Props {
  list: List;
  columns: Column[];
  place: Place;
  counted: string | null;
  sort: string | null;
  setFilter: (filter: Filter, value: string | null) => void;
  setSort: (sort: string) => void;
  clear: () => void;
  close: () => void;
  /** Whether rows are being chosen, and what begins or ends it; null where nothing can be done with several. */
  picking: { is: boolean; turn: () => void } | null;
  /** Takes the rows away as a file; null for whoever may not. */
  take: (() => void) | null;
}

/** On a phone, all that narrows a list in one place. What is pressed holds at once, and the rows behind it follow. */
export function FilterSheet({ list, columns, place, counted, sort, setFilter, setSort, clear, close, picking, take }: Props) {
  const rows = list.total === undefined ? 'Show the rows' : `Show ${list.total.toLocaleString('en')} ${list.total === 1 ? 'row' : 'rows'}`;
  return (
    <Dialog title="Filter and sort" className="sheet" close={close}>
      <div className="sheet-body">
        <Boxes filters={list.filters} whose={place} counted={counted} set={setFilter} />
        <SortBoxes columns={columns} sort={sort} set={setSort} />
        {(picking !== null || take !== null) && (
          <div className="sheet-more">
            {picking !== null && (
              <button type="button" className="choice" onClick={picking.turn}>
                <MarkOf mark="select" />
                {picking.is ? 'Stop choosing rows' : 'Choose rows'}
              </button>
            )}
            {take !== null && (
              <button type="button" className="choice" onClick={take}>
                <MarkOf mark="download" />
                Export as CSV
              </button>
            )}
          </div>
        )}
      </div>
      <div className="answers">
        <button type="button" className="button main" data-first onClick={close}>
          {rows}
        </button>
        <button type="button" className="button" onClick={clear}>
          Clear
        </button>
      </div>
    </Dialog>
  );
}
