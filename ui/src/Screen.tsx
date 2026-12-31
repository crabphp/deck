import { useEffect, useLayoutEffect, useMemo, useRef, useState, type ReactNode, type RefObject } from 'react';
import { createPortal } from 'react-dom';
import { Acting } from './act/Acting';
import { Acts, alsoOf } from './act/Acts';
import { finish } from './act/doing';
import { OpenAct } from './act/OpenAct';
import { PageContext } from './act/page';
import { go, goBack, isHeld, kept, lastAt, linkTo, useQuery } from './address';
import { useAnswer } from './answer';
import { send } from './api';
import { Cards } from './blocks/Blocks';
import { ValueText } from './blocks/Value';
import { Changes } from './form/Changes';
import { Form, type Saved } from './form/Form';
import { Icons } from './Marks';
import { Filters } from './list/Filters';
import { changed, filterName } from './list/query';
import { filtersOf, WhereContext, whereOf } from './part/where';
import { say, type Crumbs } from './parts/crumbs';
import { Trouble } from './parts/Trouble';
import { useNarrow, usePhone } from './parts/narrow';
import type { Done, Filter, FormStart, Head, List, MenuItem, Row, Screen as Answer } from './protocol';

/**
 * Asks for one screen and draws it. It is made anew for each address, so no answer is drawn at another.
 *
 * @param from The list above it in the menu, to go back to.
 * @param peek Given where it is a look at a row beside its list.
 */
export function Screen({ path, from, panel, peek }: { path: string; from: MenuItem | undefined; panel: string; peek?: Peeked }) {
  // A page that is about no row is narrowed by its address, as a list is.
  const query = useQuery();
  const filters = path.startsWith('/p/') ? filtersOf(query) : '';
  const where = useMemo(() => whereOf(path, filters), [path, filters]);
  const { answer, error, again } = useAnswer<Answer>(filters === '' ? path : `${path}?${filters}`, (screen) => screen.form !== undefined);
  // A form that is asked for once more, after it was saved, begins anew. Any other screen only changes.
  const isForm = answer?.form !== undefined;
  const number = useMemo(() => (isForm ? ++forms : 0), [isForm, answer]);
  if (error !== null) {
    const isWrong = filters !== '' && error.status >= 400 && error.status < 500 && error.status !== 404;
    if (peek !== undefined) {
      const isGone = error.status === 404 || error.status === 403;
      return <Trouble mark={isGone ? 'search' : 'warning'} title={isGone ? 'There is nothing here' : 'This could not be loaded'} message={error.message} again={isGone ? undefined : () => again()} />;
    }
    return <NotShown panel={panel} from={from} error={error} again={() => again()} without={isWrong ? path : undefined} />;
  }
  if (answer === null) {
    const bones = (
      <>
        <div className="heading">
          <span className="bone" />
        </div>
        <Bones />
      </>
    );
    return peek === undefined ? <Page>{bones}</Page> : <div className="peek-body">{bones}</div>;
  }
  return (
    <WhereContext value={where}>
      <Icons icons={answer.icons}>
        <Drawn key={number} path={path} filters={filters} screen={answer} from={from} panel={panel} peek={peek} again={() => again()} />
      </Icons>
    </WhereContext>
  );
}

let forms = 0;

/** What an address says of a row: "/r/players/7" and "/r/players/7/edit". */
function rowOf(path: string): { resource: string; key: string | undefined } {
  const [, , resource = '', key] = path.split('/');
  return { resource: decodeURIComponent(resource), key: key === undefined || key === 'new' ? undefined : decodeURIComponent(key) };
}

/** A screen that could not be had. Asking again is offered only when it may help. */
export function NotShown({ panel, from, error, again, without }: { panel: string; from?: MenuItem | undefined; error: { status: number; message: string }; again: () => void; without?: string | undefined }) {
  const isGone = error.status === 404 || error.status === 403;
  return (
    <Page>
      <Title text={isGone ? 'Not found' : 'Not shown'} trail={from === undefined ? [] : [{ label: from.label, to: lastAt(from.to) }]} panel={panel} />
      <div className="card">
        <Trouble mark={isGone ? 'search' : 'warning'} title={isGone ? 'There is nothing here' : 'This could not be loaded'} message={error.message} again={isGone || without !== undefined ? undefined : again}>
          {without !== undefined && (
            <a className="button" {...linkTo(without)}>
              Show it without filters
            </a>
          )}
          {isGone && from !== undefined && (
            <a className="button" {...linkTo(lastAt(from.to))}>
              Back to {from.label}
            </a>
          )}
        </Trouble>
      </div>
    </Page>
  );
}

/** What of a screen is drawn beside its list, where the list itself may say more of the row. */
export interface Peeked {
  list: List;
  row: Row | undefined;
}

export function Drawn({ path = '', filters = '', screen, from, panel, peek, again = () => {} }: { path?: string; filters?: string; screen: Answer; from?: MenuItem | undefined; panel: string; peek?: Peeked | undefined; again?: () => void }) {
  const isPage = path.startsWith('/p/');
  const { resource, key } = rowOf(path);
  // A part's place says which part of the page it is, and the page's own only the page.
  const place = isPage ? whereOf(path, filters).place : { resource };
  const { form, actions, head } = screen;
  const name = head?.title ?? screen.title;
  const targets = useMemo(() => (key === undefined ? [] : [{ key, name }]), [key, name]);
  const isNarrow = useNarrow();
  const beside = screen.blocks.filter((block) => block.is === 'aside');
  const main = screen.blocks.filter((block) => block.is !== 'aside');
  // One that stands open is written in at the foot, and needs no button.
  const open = form === undefined ? actions.find((act) => act.open === true && act.off !== true) : undefined;
  const buttons = actions.filter((act) => act !== open);
  const isEdit = form?.key !== undefined;
  const changes = isEdit && head !== undefined && <Changes head={head} blocks={screen.blocks} />;
  const body = (
    <div className={(beside.length === 0 && !changes) || peek !== undefined ? '' : 'beside'}>
      <div className="stack">
        <Cards blocks={peek === undefined ? main : [...main, ...beside]} isGrid={isPage} />
      </div>
      {peek === undefined && (beside.length > 0 || changes) && (
        <div className="stack">
          {changes}
          <Cards blocks={beside} />
        </div>
      )}
    </div>
  );
  const acts = (
    <Acts acts={buttons} at="page" targets={targets} main={key !== undefined && form === undefined && open === undefined} most={peek !== undefined ? 3 : isNarrow ? 2 : 4} also={peek === undefined ? [] : alsoOf(peek.list, peek.row, actions, name)} />
  );
  const composer = open !== undefined && <OpenAct key={`${open.name} ${key ?? ''}`} act={open} targets={targets} place={place} />;
  const set = (filter: Filter, value: string | null) => {
    const next = changed(filters, { [filterName(filter)]: value ?? '' });
    // The parts keep their own order and filters, but begin again at their first rows: a cursor belongs to one set of them.
    const lists = Object.fromEntries(Object.entries(kept().lists ?? {}).map(([id, list]) => [id, { query: changed(list.query ?? '', {}) }]));
    go(`${path}?${next}`, { state: { lists } });
  };
  const asks = screen.filters ?? [];
  // One that is always set to something stands beside the title. Several stay in reach while one reads down.
  const isInHead = asks.length === 1 && asks[0]?.kept === true;
  const narrows = asks.length > 0 && (
    <div className={isInHead ? 'narrowed' : 'narrows'} role="group" aria-label="What this page shows">
      <Filters filters={asks} whose={place} set={set} />
    </div>
  );
  const inside = () => {
    if (peek !== undefined) {
      return (
        <>
          <div className="peek-body" data-scrolls>
            <Hero title={screen.title} head={head} level="h2" />
            {(buttons.length > 0 || peek.row !== undefined) && <div className="do">{acts}</div>}
            {body}
          </div>
          {composer}
        </>
      );
    }
    const trail = [...(from === undefined ? [] : [{ label: from.label, to: lastAt(from.to) }]), ...(isEdit && head !== undefined ? [{ label: head.title, to: pageOf(form) }] : [])];
    const title = (
      <Title text={screen.title} crumb={isEdit ? 'Edit' : undefined} says={screen.text} trail={trail} panel={panel} head={form === undefined ? head : undefined} beside={isInHead && narrows}>
        {buttons.length > 0 && acts}
      </Title>
    );
    if (form !== undefined) {
      return (
        <Form
          isScreen
          start={form}
          blocks={screen.blocks}
          save={(saved) => save(form, saved)}
          done={(answer) => {
            finish(answer, true);
            if (answer.to === undefined) again();
          }}
          cancel={() => goBack(form.key === undefined ? listOf(form) : pageOf(form))}
          {...(isEdit ? { discard: again } : {})}
          title={title}
        >
          {body}
        </Form>
      );
    }
    return (
      <Page>
        {title}
        {!isInHead && narrows}
        {body}
        {composer}
      </Page>
    );
  };
  return (
    <Acting
      place={place}
      done={(_, answer) => {
        // The fields may have changed with it. A form that is written in stays as it is.
        if (form !== undefined && answer.to === undefined && !isHeld()) again();
      }}
    >
      <PageContext value={targets}>{inside()}</PageContext>
    </Acting>
  );
}

/** A screen that is read from its top to its end, and scrolled within itself. */
export function Page({ children }: { children: ReactNode }) {
  return (
    <div className="page" data-scroller>
      <div className="inner">{children}</div>
    </div>
  );
}

/** A form that is a screen is always a resource's. */
const listOf = ({ resource = '' }: FormStart): string => `/r/${encodeURIComponent(resource)}`;
const pageOf = (form: FormStart): string => `${listOf(form)}/${encodeURIComponent(form.key ?? '')}`;

const save = (form: FormStart, { opened, ...saved }: Saved): Promise<Done> =>
  form.key === undefined ? send<Done>(listOf(form), 'POST', saved) : send<Done>(pageOf(form), 'PATCH', { ...saved, opened });

interface TitleProps {
  text: string;
  /** What it is called in the bar, where what leads to it says the rest. */
  crumb?: string | undefined;
  says?: string | undefined;
  /** What leads to it. */
  trail?: Crumbs['trail'];
  panel: string;
  head?: Head | undefined;
  /** How many rows a list has in all. */
  total?: number | undefined;
  /** Whether it is the head of a list, whose buttons stand in the bar on a phone. */
  isList?: boolean;
  beside?: ReactNode;
  children?: ReactNode;
}

/** The screen's heading. A new screen is told to a screen reader by going to it. */
export function Title({ text, crumb, says, trail = [], panel, head, total, isList = false, beside, children }: TitleProps) {
  const heading = useRef<HTMLHeadingElement>(null);
  const isPhone = usePhone();
  const [slot, setSlot] = useState<HTMLElement | null>(null);
  const way = JSON.stringify(trail);
  useEffect(() => {
    document.title = `${text} · ${panel}`;
    say({ trail: JSON.parse(way) as Crumbs['trail'], text: crumb ?? text });
    return () => say(null);
  }, [text, crumb, way, panel]);
  useEffect(() => {
    const { activeElement } = document;
    if (activeElement === null || activeElement === document.body || activeElement.closest('nav') !== null) {
      heading.current?.focus({ preventScroll: true });
    }
  }, [text]);
  useLayoutEffect(() => setSlot(isPhone && isList ? document.getElementById('top-acts') : null), [isPhone, isList]);
  const acts = children && <div className="acts">{children}</div>;
  return (
    <div className={`heading ${isList ? 'of-list' : ''} ${head === undefined ? '' : 'of-row'}`}>
      <div className="line">
        {head === undefined ? (
          <div>
            <h1 ref={heading} tabIndex={-1}>
              {text}
            </h1>
            {total !== undefined && <span className="total">{total.toLocaleString('en')}</span>}
            {says !== undefined && <p>{says}</p>}
          </div>
        ) : (
          <Hero title={text} head={head} level="h1" heading={heading} />
        )}
        {beside}
        {slot === null ? acts : createPortal(children, slot)}
      </div>
    </div>
  );
}

/** A row's picture and name, with what is said right under them. */
function Hero({ title, head, level: Level, heading }: { title: string; head: Head | undefined; level: 'h1' | 'h2'; heading?: RefObject<HTMLHeadingElement | null> }) {
  return (
    <div className="hero">
      {head?.picture !== undefined && <img src={head.picture} alt="" />}
      <div>
        <Level ref={heading} tabIndex={-1}>
          {title}
        </Level>
        {head?.under !== undefined && (
          <p className="under-name">
            <ValueText value={head.under} />
          </p>
        )}
        {head?.marks !== undefined && (
          <p className="hero-marks">
            {head.marks.map((mark, index) => (
              <span key={index}>
                <ValueText value={mark} />
              </span>
            ))}
          </p>
        )}
      </div>
    </div>
  );
}

function Bones() {
  return (
    <div role="status" className="stack">
      <span className="sr-only">Loading</span>
      {[6, 4].map((count) => (
        <div key={count} className="card">
          <div className="body fits">
            <div className="grid" data-columns={count === 6 ? 2 : 4}>
              {Array.from({ length: count }, (_, index) => (
                <div key={index} className="item">
                  <span className="bone label" />
                  <span className="bone" />
                </div>
              ))}
            </div>
          </div>
        </div>
      ))}
    </div>
  );
}
