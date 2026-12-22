import type { MouseEvent, ReactNode } from 'react';
import { linkProps, RowActs } from '../act/Acts';
import { addressOf, isElsewhere, withinPanel, type Target } from '../act/doing';
import { go } from '../address';
import { MarkAlone } from '../blocks/Shows';
import { ValueText } from '../blocks/Value';
import { MarkOf } from '../Marks';
import type { Column, List, Row, Value } from '../protocol';
import type { ChosenRows } from './chosen';

interface Props {
  id: string;
  name: string;
  list: List;
  columns: Column[];
  isNarrow: boolean;
  sort: string | null;
  setSort: (sort: string) => void;
  /** Null where nothing can be done with several. */
  chosen: ChosenRows | null;
  /** The actions that stand open in a row; the others are in its menu. */
  open: Set<string>;
}

/** Up to this many letters a value stays on one line; every date is shorter. */
const SHORT = 30;
const isLong = (value: Value | null): boolean => value !== null && (value.text.length > SHORT || value.text.includes('\n'));

/** The value whose words are a row's name: the first that has some, and is no link itself unless that is no matter. */
function namingColumn(columns: Column[], cell: (column: Column) => Value | null, orLink = false): Column | undefined {
  return columns.find((column) => {
    const value = cell(column);
    return column.is === 'text' && value !== null && value.text.trim() !== '' && (orLink || value.link === undefined) && value.badge === undefined;
  });
}

/** What a row is called, whichever of its columns are shown. */
export function nameOf(list: List, row: Row): string {
  const cell = (column: Column) => row.cells[list.columns.indexOf(column)] ?? null;
  const naming = namingColumn(list.columns, cell);
  return (naming === undefined ? undefined : cell(naming)?.text) ?? row.key;
}

export function Rows({ id, name, list, columns, isNarrow, sort, setSort, chosen, open }: Props) {
  const place = new Map(list.columns.map((column, index) => [column.name, index]));
  const cell = (row: Row, column: Column): Value | null => row.cells[place.get(column.name) ?? -1] ?? null;
  const opens = (row: Row): Column | undefined => namingColumn(columns, (column) => cell(row, column));
  const linked = (row: Row, inside: ReactNode) => (
    <a id={`${id}-${row.key}`} className="open" {...linkProps(row.to ?? '')}>
      {inside}
    </a>
  );
  const drawn = (row: Row, column: Column) => {
    const value = cell(row, column);
    const isLink = row.to !== undefined && opens(row) === column;
    if (value === null) return <span className="none">—</span>;
    const inside = <Cell column={column} value={isLink ? withoutCopy(value) : value} inLink={isLink} />;
    return isLink ? (
      <>
        {linked(row, inside)}
        {value.copy !== undefined && <ValueText value={{ text: '', copy: value.copy }} />}
      </>
    ) : (
      inside
    );
  };
  /** A row without words still has a link, by its key. */
  const bare = (row: Row) => row.to !== undefined && opens(row) === undefined && linked(row, <span className="sr-only">Open {row.key}</span>);

  const page = list.rows.map((row): Target => ({ key: row.key, name: nameOf(list, row) }));
  const target = (row: Row): Target => page[list.rows.indexOf(row)] ?? { key: row.key, name: row.key };
  const tick = (row: Row) =>
    chosen !== null && (
      <label className="ticks">
        <input
          type="checkbox"
          className="tick"
          aria-label={`Choose ${target(row).name}`}
          checked={chosen.has(row.key)}
          onChange={(event) => chosen.turn(target(row), event.target.checked, (event.nativeEvent as unknown as { shiftKey?: boolean }).shiftKey === true, page)}
        />
      </label>
    );
  const all = chosen !== null && (
    <All page={page} chosen={chosen} />
  );
  const acts = (row: Row) => <RowActs acts={list.actions} open={open} target={target(row)} can={row.can} off={row.off} links={row.links} />;
  const hasActs = list.actions.length > 0 && list.rows.some((row) => row.can.length > 0);
  const marks = (row: Row) => (chosen?.has(row.key) === true ? { 'data-chosen': true } : {});

  if (isNarrow) {
    // The longest value of a column says how much of a card's width it has, so that it stands at the same place in each.
    const room = new Map(
      columns.map((column) => {
        const longest = Math.max(...list.rows.map((row) => (cell(row, column)?.text.length ?? 0) + (cell(row, column)?.copy === undefined ? 0 : 7)));
        return [column, column.is === 'icon' ? '' : longest > 26 ? 'wide' : longest > 12 ? 'middle' : ''];
      }),
    );
    return (
      <div className="rows">
        {chosen !== null && list.rows.length > 1 && (
          <label className="all">
            {all}
            <span>All on this page</span>
          </label>
        )}
        <ul className="cards" aria-label={name}>
          {list.rows.map((row) => {
            const image = columns.find((column) => column.is === 'image' && cell(row, column)?.image !== undefined);
            // The first value of a row that opens is the link to it, and no link can be in another.
            const first = namingColumn(columns, (column) => cell(row, column), row.to === undefined) ?? columns.find((column) => column.is === 'text' && cell(row, column) !== null);
            const rest = columns.filter((column) => column !== first && column !== image && cell(row, column) !== null);
            return (
              <li key={row.key} {...whole(row)} {...marks(row)}>
                <div className="first">
                  {tick(row)}
                  {image !== undefined && drawn(row, image)}
                  <div>
                    {first !== undefined && drawn(row, first)}
                    {bare(row)}
                  </div>
                  {hasActs && <div className="acts">{acts(row)}</div>}
                </div>
                {rest.length > 0 && (
                  <dl>
                    {rest.map((column) => (
                      <div key={column.name} className={room.get(column)}>
                        <dt>{column.label}</dt>
                        <dd>{drawn(row, column)}</dd>
                      </div>
                    ))}
                  </dl>
                )}
              </li>
            );
          })}
        </ul>
      </div>
    );
  }
  return (
    <div className="rows">
      <table aria-label={name}>
        <thead>
          <tr>
            {chosen !== null && (
              <th scope="col" className="ticking">
                <label className="ticks">{all}</label>
              </th>
            )}
            {columns.map((column) => (
              <Head key={column.name} column={column} sort={sort} setSort={setSort} />
            ))}
            {hasActs && (
              <th scope="col" className="acting">
                <span className="sr-only">Actions</span>
              </th>
            )}
          </tr>
        </thead>
        <tbody>
          {list.rows.map((row) => (
            <tr key={row.key} {...whole(row)} {...marks(row)}>
              {chosen !== null && <td className="ticking">{tick(row)}</td>}
              {columns.map((column, index) => (
                <td key={column.name} className={`${column.end === true ? 'end ' : ''}${column.is === 'text' && isLong(cell(row, column)) ? 'long' : 'short'}`}>
                  {drawn(row, column)}
                  {index === 0 && bare(row)}
                </td>
              ))}
              {hasActs && (
                <td className="acting">
                  <div className="acts">{acts(row)}</div>
                </td>
              )}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/** All rows of the page at once. Pressed with only some chosen it chooses the rest. */
function All({ page, chosen }: { page: Target[]; chosen: ChosenRows }) {
  const count = page.filter(({ key }) => chosen.has(key)).length;
  return (
    <input
      ref={(box) => {
        if (box !== null) box.indeterminate = count > 0 && count < page.length;
      }}
      type="checkbox"
      className="tick"
      aria-label="Choose all on this page"
      checked={page.length > 0 && count === page.length}
      onChange={() => chosen.turnAll(page, count < page.length)}
    />
  );
}

const withoutCopy = ({ copy: _, ...value }: Value): Value => value;

/** What stands above the row's link, such as a value with a hint, opens the row as well. */
function whole(row: Row) {
  const { to } = row;
  if (to === undefined) return {};
  return {
    className: 'goes',
    onClick: (event: MouseEvent) => {
      if (event.defaultPrevented || !(event.target instanceof Element) || event.target.closest('a, button, label, .acting, [popover], dialog') !== null) return;
      const address = addressOf(to);
      if (event.metaKey || event.ctrlKey || event.shiftKey) window.open(address, '_blank', 'noopener');
      else if (isElsewhere(to)) location.assign(address);
      else go(withinPanel(to));
    },
  };
}

function Head({ column, sort, setSort }: { column: Column; sort: string | null; setSort: (sort: string) => void }) {
  const isUp = sort === column.name;
  const isDown = sort === `-${column.name}`;
  const label = (
    <span {...(column.help === undefined ? {} : { 'data-tip': column.help })}>
      {column.label}
      {column.help !== undefined && <span className="sr-only"> ({column.help})</span>}
    </span>
  );
  return (
    <th scope="col" className={column.end === true ? 'end' : ''} {...(isUp ? { 'aria-sort': 'ascending' as const } : isDown ? { 'aria-sort': 'descending' as const } : {})}>
      {column.sortable === true ? (
        <button type="button" onClick={() => setSort(isUp ? `-${column.name}` : column.name)}>
          {label}
          <MarkOf mark="ascending" className={isDown ? 'turned' : ''} />
        </button>
      ) : (
        <span>{label}</span>
      )}
    </th>
  );
}

function Cell({ column, value, inLink }: { column: Column; value: Value; inLink: boolean }) {
  let inside: ReactNode;
  if (column.is === 'image' && value.image !== undefined) inside = <img src={value.image} alt={value.text} loading="lazy" />;
  else if (column.is === 'icon') inside = <MarkAlone value={value} />;
  else if (column.is === 'code') inside = <code className="block">{value.text}</code>;
  else if (column.mono === true) inside = <code>{value.text}</code>;
  return (
    <ValueText value={value} inLink={inLink}>
      {inside}
    </ValueText>
  );
}
