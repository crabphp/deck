import { useState } from 'react';
import { root } from '../api';
import { MarkOf } from '../Marks';
import { Menu } from '../parts/Menu';
import { DENSITIES, readKept, set, useSettings, writeKept, type Density } from '../parts/settings';
import type { Column } from '../protocol';

type Choices = Record<string, boolean>;

/**
 * Which columns someone has hidden or shown, kept in their browser. Every
 * row's own list of the same kind shares them: the key is not part of the place.
 */
export function useShown(source: string, columns: Column[]) {
  const place = `deck:columns:${root()}${source.replace(/([?&])key=[^&]*&?/, '$1')}`;
  const [choices, choose] = useState(() => readKept<Choices>(place, {}, (kept) => typeof kept === 'object' && kept !== null));
  const shown = (column: Column): boolean => (column.toggleable === true ? choices[column.name] : undefined) ?? column.off !== true;
  const put = (next: Choices) => {
    choose(next);
    writeKept(place, next);
  };
  return {
    shown,
    show: (name: string, isShown: boolean) => {
      const known = new Set(columns.map((column) => column.name));
      put({ ...Object.fromEntries(Object.entries(choices).filter(([column]) => known.has(column))), [name]: isShown });
    },
    /** Whether any is not as it was described, and what makes them so again. */
    isChanged: columns.some((column) => column.toggleable === true && shown(column) !== (column.off !== true)),
    reset: () => put({}),
  };
}
export type Shown = ReturnType<typeof useShown>;

/** How a list looks: how high its rows are, and which of its columns are shown. */
export function Display({ columns, of, hasDensity }: { columns: Column[]; of: Shown; hasDensity: boolean }) {
  const { density } = useSettings();
  return (
    <Menu
      className="button display"
      label="Display"
      button={
        <>
          <MarkOf mark="columns" />
          <span>{hasDensity ? 'Display' : 'Columns'}</span>
        </>
      }
    >
      {hasDensity && (
        <>
          <p className="title">Row height</p>
          <div className="segments" role="group" aria-label="Row height">
            {(Object.keys(DENSITIES) as Density[]).map((name) => (
              <button key={name} type="button" aria-pressed={name === density} onClick={() => set({ density: name })}>
                {DENSITIES[name]}
              </button>
            ))}
          </div>
        </>
      )}
      {columns.length > 0 && (
        <>
          {hasDensity && <hr />}
          <p className="title">Columns</p>
          {columns.map((column) => (
            <label key={column.name} className="choice">
              <input type="checkbox" className="tick" checked={of.shown(column)} onChange={(event) => of.show(column.name, event.target.checked)} />
              {column.label}
            </label>
          ))}
          {of.isChanged && (
            <>
              <hr />
              <button type="button" className="choice" onClick={of.reset}>
                <MarkOf mark="undo" />
                Default columns
              </button>
            </>
          )}
        </>
      )}
    </Menu>
  );
}
