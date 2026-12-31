import type { MouseEvent, ReactNode } from 'react';
import { linkTo } from '../address';
import { IconOf, MarkOf } from '../Marks';
import { Menu } from '../parts/Menu';
import type { Act, At, List, Row } from '../protocol';
import { busyName, useActing } from './Acting';
import { addressOf, isElsewhere, withinPanel, type Target } from './doing';

/** What a link to an address of PHP's needs, wherever it leads. */
export function linkProps(to: string, newTab = false) {
  if (newTab) return { href: addressOf(to), target: '_blank', rel: 'noopener' };
  if (isElsewhere(to)) return { href: to };
  return linkTo(withinPanel(to));
}

export interface One {
  act: Act;
  at: At;
  targets: Target[];
  /** Where a link of a row leads; one at a head says it itself. */
  link?: string | undefined;
  off: boolean;
}

/** One thing to do: a link where it leads somewhere, and a button where it does something. */
function Doing({ act, at, targets, link, off, className, bare = false }: One & { className: string; bare?: boolean }) {
  const { start, busy } = useActing();
  const isBusy = busy === busyName(act, at, targets);
  const to = link ?? act.link;
  const words = bare ? <span className="sr-only">{act.label}</span> : <span>{act.label}</span>;
  const inside = (
    <>
      {isBusy ? <span className="spin" /> : act.mark !== undefined && <IconOf name={act.mark} />}
      {words}
      {isBusy && <span className="sr-only">, working</span>}
      {act.newTab === true && to !== undefined && <span className="sr-only"> (opens a new tab)</span>}
    </>
  );
  const tip = bare ? { 'data-tip': act.label } : {};
  const close = (event: MouseEvent<HTMLElement>) => {
    event.currentTarget.closest<HTMLElement>('[popover]')?.hidePopover();
  };
  if (to !== undefined && !off) {
    const link = linkProps(to, act.newTab);
    return (
      <a
        className={className}
        {...tip}
        {...link}
        onClick={(event) => {
          close(event);
          if ('onClick' in link) link.onClick(event);
        }}
      >
        {inside}
      </a>
    );
  }
  return (
    <button
      type="button"
      className={className}
      {...tip}
      aria-disabled={off || isBusy}
      {...(act.form === true || act.confirm !== undefined ? { 'aria-haspopup': 'dialog' as const } : {})}
      onClick={(event) => {
        if (off || isBusy) return;
        close(event);
        start(act, at, targets);
      }}
    >
      {inside}
    </button>
  );
}

const quietly = (act: Act): boolean => act.quiet === true && act.mark !== undefined;

/** How many buttons with words, and how many marks, stand in a row before the rest is a menu. */
const WORDS = 2;
const MARKS = 4;

/** Which actions of a list stand open in its rows. It is settled for all of its rows, so that they stand under one another. */
export function openOf(acts: Act[], isNarrow: boolean): Set<string> {
  if (isNarrow) return new Set(acts.length === 1 ? [acts[0]?.name ?? ''] : []);
  const quiet = acts.filter(quietly);
  const worded = acts.length - quiet.length;
  // Beside marks alone, words would take the room of a column: they are in the menu then.
  if ((worded === 0 || quiet.length === 0) && worded <= WORDS && acts.length <= MARKS) return new Set(acts.map(({ name }) => name));
  if (quiet.length > 0 && quiet.length < MARKS) return new Set(quiet.map(({ name }) => name));
  return new Set();
}

/** What can be done with one row. */
export function RowActs({ acts, open, target, can, off, links }: { acts: Act[]; open: Set<string>; target: Target; can: string[]; off: string[] | undefined; links: Record<string, string> | undefined }) {
  const mine = acts.filter((act) => can.includes(act.name));
  const one = (act: Act): One => ({ act, at: 'row', targets: [target], link: links?.[act.name], off: off?.includes(act.name) === true });
  const menu = mine.filter((act) => !open.has(act.name));
  return (
    <>
      {mine
        .filter((act) => open.has(act.name))
        .map((act) => (
          <Doing key={act.name} {...one(act)} bare={quietly(act)} className={quietly(act) ? `plain ${act.color ?? ''}` : `button small ${act.color ?? ''}`} />
        ))}
      {menu.length > 0 && (
        <More name={target.name}>
          {menu.map((act) => (
            <Doing key={act.name} {...one(act)} className={`choice ${act.color ?? ''}`} />
          ))}
        </More>
      )}
    </>
  );
}

function More({ name, children }: { name?: string; children: ReactNode }) {
  const label = name === undefined ? 'More actions' : `Actions for ${name}`;
  return (
    <Menu
      className={name === undefined ? 'button dots' : 'plain dots'}
      label={label}
      button={
        <>
          <MarkOf mark="dots" />
          <span className="sr-only">{label}</span>
        </>
      }
    >
      {children}
    </Menu>
  );
}

/** Whether it goes on with the row: not one that only asks for a yes, as that is a step to think about, nor one that leads away from it or is a mark alone. */
const isForward = (act: Act): boolean => (act.confirm === undefined || act.form === true) && act.newTab !== true && !quietly(act);

/**
 * Buttons at a head, or for the rows that are chosen.
 *
 * @param main Whether one of them is what one mostly comes for, such as making a new row or answering a ticket: the first without a colour.
 * @param also What can be done to the row in its list and is not said again on its page. It is in the menu.
 * @param most How many stand open; the others are in a menu, the last of them first.
 */
export function Acts({ acts, at, targets, main = false, most = 4, also = [] }: { acts: Act[]; at: At; targets: Target[]; main?: boolean; most?: number; also?: One[] }) {
  const fits = acts.length <= most ? acts.length : most - 1;
  const one = (act: Act): One => ({ act, at, targets, off: act.off === true });
  const first = main ? acts.find((act) => act.color === undefined && (at !== 'page' || isForward(act))) : undefined;
  const open = acts.slice(0, fits);
  // What one comes for is not looked for in a menu.
  if (first !== undefined && !open.includes(first)) open.splice(-1, 1, first);
  const menu = acts.filter((act) => !open.includes(act));
  return (
    <>
      {open.map((act) => (
        <Doing key={act.name} {...one(act)} bare={quietly(act)} className={`button ${act === first ? 'main' : (act.color ?? '')} ${quietly(act) ? 'square' : ''}`} />
      ))}
      {(menu.length > 0 || also.length > 0) && (
        <More>
          {[...menu.map(one), ...also].map((its) => (
            <Doing key={`${its.at} ${its.act.name}`} {...its} className={`choice ${its.act.color ?? ''}`} />
          ))}
        </More>
      )}
    </>
  );
}

/** What a list lets one do to a row, but for what its page says already. */
export function alsoOf(list: List, row: Row | undefined, said: Act[], name: string): One[] {
  if (row === undefined) return [];
  const known = new Set(said.map((act) => act.name));
  return list.actions
    .filter((act) => row.can.includes(act.name) && !known.has(act.name))
    .map((act) => ({ act, at: 'row', targets: [{ key: row.key, name }], link: row.links?.[act.name], off: row.off?.includes(act.name) === true }));
}
