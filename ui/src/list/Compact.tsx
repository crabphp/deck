import { linkProps } from '../act/Acts';
import type { Target } from '../act/doing';
import { ValueText } from '../blocks/Value';
import type { Column, List, Row, Value } from '../protocol';
import type { ChosenRows } from './chosen';
import { namingColumn, RowActions, Tick, whole, type Look } from './Rows';

interface Props {
  id: string;
  name: string;
  list: List;
  columns: Column[];
  sort: string | null;
  page: Target[];
  /** Null where rows are not being chosen. */
  chosen: ChosenRows | null;
  look: Look | null;
  hasActs: boolean;
}

/** How many values stand at the end of a line, where the list is one of lines everywhere. */
const ENDS = 3;

/**
 * Each row as one line: its picture, its name with a few words under it, and
 * at the end what says most of it. The rest is on the row's page.
 */
export function Compact({ id, name, list, columns, sort, page, chosen, look, hasActs }: Props) {
  return (
    <ul className={`lines ${list.cards === true ? 'always' : ''}`} aria-label={name}>
      {list.rows.map((row, index) => {
        const cell = (column: Column): Value | null => row.cells[list.columns.indexOf(column)] ?? null;
        const lead = namingColumn(columns, cell) ?? columns.find((column) => column.is === 'text' && cell(column) !== null);
        const value = lead === undefined ? null : cell(lead);
        const image = columns.find((column) => column.is === 'image' && cell(column)?.image !== undefined);
        const picture = value?.picture ?? (image === undefined ? undefined : cell(image)?.image);
        const others = columns.filter((column) => column !== lead && column.is !== 'image' && column.is !== 'code' && cell(column) !== null && cell(column)?.text !== value?.under);
        const under = value?.under ?? undefined;
        // A number says nothing without what it counts, and there is no room for that here.
        const [second] = under === undefined && list.cards !== true ? others.filter((column) => column.end !== true && isPlain(cell(column))) : [];
        const ends = list.cards === true ? others.slice(0, ENDS) : endsOf(others.filter((column) => column !== second), cell, sort);
        const target = page[index] ?? { key: row.key, name: row.key };
        return (
          <li key={row.key} {...whole(row, look)} {...(chosen?.has(row.key) === true ? { 'data-chosen': true } : {})}>
            {chosen !== null && <Tick target={target} page={page} chosen={chosen} />}
            {picture !== undefined && <img className="face" src={picture} alt="" loading="lazy" />}
            <div className="who">
              {row.to === undefined ? <span className="open">{value?.text ?? row.key}</span> : <a id={`${id}-${row.key}`} className="open" {...linkProps(row.to)} {...lookAt(row, look)}>{value?.text ?? `Open ${row.key}`}</a>}
              {under !== undefined ? <small>{under}</small> : second !== undefined && <small>{cell(second)?.text}</small>}
            </div>
            {ends.length > 0 && (
              <div className="ends">
                {ends.map((column) => {
                  const end = cell(column);
                  return (
                    end !== null && (
                      <span key={column.name}>
                        <span className="sr-only">{column.label}: </span>
                        <ValueText value={{ text: end.text, ...pick(end) }} inLink />
                      </span>
                    )
                  );
                })}
              </div>
            )}
            {hasActs && (
              <div className="acts">
                <RowActions list={list} row={row} target={target} open={new Set()} />
              </div>
            )}
          </li>
        );
      })}
    </ul>
  );
}

const lookAt = (row: Row, look: Look | null) => (look === null ? {} : { onClick: look.click(row) });
const isPlain = (value: Value | null): boolean => value !== null && value.badge === undefined && value.icon === undefined && value.color === undefined;
const isLoud = (value: Value | null): boolean => value?.badge !== undefined && value.badge !== 'gray';
/** Only how a value looks: nothing in a line can be pressed but the line. */
const pick = ({ badge, color, icon, ink }: Value): Partial<Value> => ({ ...(badge === undefined ? {} : { badge }), ...(color === undefined ? {} : { color }), ...(icon === undefined ? {} : { icon }), ...(ink === undefined ? {} : { ink }) });

/** Two values for the end of a line: what stands out in this row or else has a mark, and what the rows are in order of. */
function endsOf(columns: Column[], cell: (column: Column) => Value | null, sort: string | null): Column[] {
  const first = columns.find((column) => isLoud(cell(column))) ?? columns.find((column) => !isPlain(cell(column))) ?? columns[0];
  const rest = columns.filter((column) => column !== first);
  const sorted = rest.find((column) => column.name === sort?.replace(/^-/, ''));
  const second = sorted ?? rest.find((column) => isPlain(cell(column)));
  return [first, second].filter((column) => column !== undefined);
}
