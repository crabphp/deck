import { useEffect, useMemo, useRef, type ReactNode } from 'react';
import { Acting } from './act/Acting';
import { Acts } from './act/Acts';
import { finish } from './act/doing';
import { PageContext } from './act/page';
import { go, goBack, isHeld, kept, lastAt, linkTo, useQuery } from './address';
import { useAnswer } from './answer';
import { send } from './api';
import { Cards } from './blocks/Blocks';
import { Form, type Saved } from './form/Form';
import { Icons, MarkOf } from './Marks';
import { Filters } from './list/Filters';
import { changed, filterName } from './list/query';
import { filtersOf, WhereContext, whereOf } from './part/where';
import { Trouble } from './parts/Trouble';
import { useNarrow } from './parts/narrow';
import type { Done, FormStart, MenuItem, Screen as Answer } from './protocol';

/**
 * Asks for one screen and draws it. It is made anew for each address, so no answer is drawn at another.
 *
 * @param from The list above it in the menu, to go back to.
 */
export function Screen({ path, from, panel }: { path: string; from: MenuItem | undefined; panel: string }) {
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
    return <NotShown panel={panel} from={from} error={error} again={() => again()} without={isWrong ? path : undefined} />;
  }
  if (answer === null) {
    return (
      <>
        <div className="heading">
          {from !== undefined && <Crumb to={from} />}
          <span className="bone" />
        </div>
        <Bones />
      </>
    );
  }
  return (
    <WhereContext value={where}>
      <Icons icons={answer.icons}>
        <Drawn key={number} path={path} filters={filters} screen={answer} from={from} panel={panel} again={() => again()} />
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
    <>
      <Title text={isGone ? 'Not found' : 'Not shown'} from={from} panel={panel} />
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
    </>
  );
}

export function Drawn({ path = '', filters = '', screen, from, panel, again = () => {} }: { path?: string; filters?: string; screen: Answer; from?: MenuItem | undefined; panel: string; again?: () => void }) {
  const isPage = path.startsWith('/p/');
  const { resource, key } = rowOf(path);
  // A part's place says which part of the page it is, and the page's own only the page.
  const place = isPage ? whereOf(path, filters).place : { resource };
  const targets = useMemo(() => (key === undefined ? [] : [{ key, name: screen.title }]), [key, screen.title]);
  const isNarrow = useNarrow();
  const beside = screen.blocks.filter((block) => block.is === 'aside');
  const main = screen.blocks.filter((block) => block.is !== 'aside');
  const body = (
    <div className={beside.length === 0 ? '' : 'beside'}>
      <div className="stack">
        <Cards blocks={main} isGrid={isPage} />
      </div>
      {beside.length > 0 && (
        <div className="stack">
          <Cards blocks={beside} />
        </div>
      )}
    </div>
  );
  const { form, actions } = screen;
  return (
    <Acting
      place={place}
      done={(_, answer) => {
        // The fields may have changed with it. A form that is written in stays as it is.
        if (form !== undefined && answer.to === undefined && !isHeld()) again();
      }}
    >
      <PageContext value={targets}>
        <Title text={screen.title} says={screen.text} from={from} panel={panel}>
          {actions.length > 0 && <Acts acts={actions} at="page" targets={targets} main={key !== undefined && form === undefined} most={isNarrow ? 2 : 4} />}
        </Title>
        {screen.filters !== undefined && screen.filters.length > 0 && (
          <div className="narrows" role="group" aria-label="What this page shows">
            <Filters
              filters={screen.filters}
              whose={place}
              set={(filter, value) => {
                const next = changed(filters, { [filterName(filter)]: value ?? '' });
                // The parts keep their own order and filters, but begin again at their first rows: a cursor belongs to one set of them.
                const lists = Object.fromEntries(Object.entries(kept().lists ?? {}).map(([id, list]) => [id, { query: changed(list.query ?? '', {}) }]));
                go(`${path}?${next}`, { state: { lists } });
              }}
            />
          </div>
        )}
        {form === undefined ? (
          body
        ) : (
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
          >
            {body}
          </Form>
        )}
      </PageContext>
    </Acting>
  );
}

/** A form that is a screen is always a resource's. */
const listOf = ({ resource = '' }: FormStart): string => `/r/${encodeURIComponent(resource)}`;
const pageOf = (form: FormStart): string => `${listOf(form)}/${encodeURIComponent(form.key ?? '')}`;

const save = (form: FormStart, { opened, ...saved }: Saved): Promise<Done> =>
  form.key === undefined ? send<Done>(listOf(form), 'POST', saved) : send<Done>(pageOf(form), 'PATCH', { ...saved, opened });

/** The screen's heading. A new screen is told to a screen reader by going to it. */
export function Title({ text, says, from, panel, children }: { text: string; says?: string | undefined; from?: MenuItem | undefined; panel: string; children?: ReactNode }) {
  const heading = useRef<HTMLHeadingElement>(null);
  useEffect(() => {
    document.title = `${text} · ${panel}`;
    const { activeElement } = document;
    if (activeElement === null || activeElement === document.body || activeElement.closest('nav') !== null) {
      heading.current?.focus({ preventScroll: true });
    }
  }, [text, panel]);
  return (
    <div className="heading">
      {from !== undefined && <Crumb to={from} />}
      <div className="line">
        <div>
          <h1 ref={heading} tabIndex={-1}>
            {text}
          </h1>
          {says !== undefined && <p>{says}</p>}
        </div>
        {children && <div className="acts">{children}</div>}
      </div>
    </div>
  );
}

/** The way back to the list, as it was left. */
function Crumb({ to }: { to: MenuItem }) {
  return (
    <a className="crumb" {...linkTo(lastAt(to.to))}>
      <MarkOf mark="back" />
      {to.label}
    </a>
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
