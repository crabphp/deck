import { useState } from 'react';
import { root } from '../api';
import { MarkOf } from '../Marks';
import { Menu } from '../parts/Menu';
import type { Column } from '../protocol';

type Choices = Record<string, boolean>;

function read(place: string): Choices {
  try {
    const choices: unknown = JSON.parse(localStorage.getItem(place) ?? '{}');
    return typeof choices === 'object' && choices !== null ? (choices as Choices) : {};
  } catch {
    // A browser that keeps nothing, or something else under this name: the list is as it was described.
    return {};
  }
}

/**
 * Which columns someone has hidden or shown, kept in their browser. Every
 * row's own list of the same kind shares them: the key is not part of the place.
 */
export function useShown(source: string, columns: Column[]) {
  const place = `deck:columns:${root()}${source.replace(/([?&])key=[^&]*&?/, '$1')}`;
  const [choices, choose] = useState(() => read(place));
  const shown = (column: Column): boolean => (column.toggleable === true ? choices[column.name] : undefined) ?? column.off !== true;
  const show = (name: string, isShown: boolean) => {
    const known = new Set(columns.map((column) => column.name));
    const next = { ...Object.fromEntries(Object.entries(choices).filter(([column]) => known.has(column))), [name]: isShown };
    choose(next);
    try {
      localStorage.setItem(place, JSON.stringify(next));
    } catch {
      // Then it is so until the page is left.
    }
  };
  return [shown, show] as const;
}

export function ColumnsMenu({ columns, shown, show }: { columns: Column[]; shown: (column: Column) => boolean; show: (name: string, isShown: boolean) => void }) {
  return (
    <Menu
      className="button"
      label="Columns"
      button={
        <>
          <MarkOf mark="columns" />
          <span>Columns</span>
        </>
      }
    >
      {columns.map((column) => (
        <label key={column.name} className="choice">
          <input type="checkbox" className="tick" checked={shown(column)} onChange={(event) => show(column.name, event.target.checked)} />
          {column.label}
        </label>
      ))}
    </Menu>
  );
}
