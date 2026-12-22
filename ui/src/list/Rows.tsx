import type { MouseEvent, ReactNode } from 'react';
import { go, href, linkTo } from '../address';
import { MarkAlone } from '../blocks/Shows';
import { ValueText } from '../blocks/Value';
import { MarkOf } from '../Marks';
import type { Column, List, Row, Value } from '../protocol';

interface Props {
  id: string;
  name: string;
  list: List;
  columns: Column[];
  isNarrow: boolean;
  sort: string | null;
  setSort: (sort: string) => void;
}

/** Up to this many letters a value stays on one line; every date is shorter. */
const SHORT = 30;

const isElsewhere = (to: string): boolean => /^[a-z]+:/i.test(to);
const link = (to: string) => (isElsewhere(to) ? { href: to } : linkTo(to));

export function Rows({ id, name, list, columns, isNarrow, sort, setSort }: Props) {
  const place = new Map(list.columns.map((column, index) => [column.name, index]));
  const cell = (row: Row, column: Column): Value | null => row.cells[place.get(column.name) ?? -1] ?? null;
  /** The column whose words are the row's link: the first that has some, and is no link itself. */
  const opens = (row: Row): Column | undefined =>
    columns.find((column) => {
      const value = cell(row, column);
      return column.is === 'text' && value !== null && value.text.trim() !== '' && value.link === undefined && value.badge === undefined;
    });
  const linked = (row: Row, inside: ReactNode) => (
    <a id={`${id}-${row.key}`} className="open" {...link(row.to ?? '')}>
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
        <ul className="cards" aria-label={name}>
          {list.rows.map((row) => {
            const image = columns.find((column) => column.is === 'image' && cell(row, column)?.image !== undefined);
            const first = opens(row) ?? columns.find((column) => column.is === 'text' && cell(row, column) !== null);
            const rest = columns.filter((column) => column !== first && column !== image && cell(row, column) !== null);
            return (
              <li key={row.key} {...whole(row)}>
                <div className="first">
                  {image !== undefined && drawn(row, image)}
                  <div>
                    {first !== undefined && drawn(row, first)}
                    {bare(row)}
                  </div>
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
            {columns.map((column) => (
              <Head key={column.name} column={column} sort={sort} setSort={setSort} />
            ))}
          </tr>
        </thead>
        <tbody>
          {list.rows.map((row) => (
            <tr key={row.key} {...whole(row)}>
              {columns.map((column, index) => (
                <td key={column.name} className={`${column.end === true ? 'end ' : ''}${(cell(row, column)?.text.length ?? 0) > SHORT && column.is === 'text' ? 'long' : 'short'}`}>
                  {drawn(row, column)}
                  {index === 0 && bare(row)}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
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
      if (event.defaultPrevented || !(event.target instanceof Element) || event.target.closest('a, button') !== null) return;
      const address = isElsewhere(to) ? to : href(to);
      if (event.metaKey || event.ctrlKey || event.shiftKey) window.open(address, '_blank', 'noopener');
      else if (isElsewhere(to)) location.assign(address);
      else go(to);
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
