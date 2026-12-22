import { useEffect, useRef } from 'react';
import { lastAt, linkTo } from './address';
import { useAnswer } from './answer';
import { Cards } from './blocks/Blocks';
import { Form } from './form/Form';
import { MarkOf } from './Marks';
import { ScreenPath } from './list/ListPart';
import { Trouble } from './parts/Trouble';
import type { MenuItem, Screen as Answer } from './protocol';

/**
 * Asks for one screen and draws it. It is made anew for each address, so no answer is drawn at another.
 *
 * @param from The list above it in the menu, to go back to.
 */
export function Screen({ path, from, panel }: { path: string; from: MenuItem | undefined; panel: string }) {
  const { answer, error, again } = useAnswer<Answer>(path, (screen) => screen.form !== undefined);
  if (error !== null) return <NotShown panel={panel} from={from} error={error} again={again} />;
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
    <ScreenPath value={path}>
      <Drawn screen={answer} from={from} panel={panel} />
    </ScreenPath>
  );
}

/** A screen that could not be had. Asking again is offered only when it may help. */
export function NotShown({ panel, from, error, again }: { panel: string; from?: MenuItem | undefined; error: { status: number; message: string }; again: () => void }) {
  const isGone = error.status === 404 || error.status === 403;
  return (
    <>
      <Title text={isGone ? 'Not found' : 'Not shown'} from={from} panel={panel} />
      <div className="card">
        <Trouble mark={isGone ? 'search' : 'warning'} title={isGone ? 'There is nothing here' : 'This could not be loaded'} message={error.message} again={isGone ? undefined : again}>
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

export function Drawn({ screen, from, panel }: { screen: Answer; from?: MenuItem | undefined; panel: string }) {
  const beside = screen.blocks.filter((block) => block.is === 'aside');
  const main = screen.blocks.filter((block) => block.is !== 'aside');
  const body = (
    <div className={beside.length === 0 ? '' : 'beside'}>
      <div className="stack">
        <Cards blocks={main} />
      </div>
      {beside.length > 0 && (
        <div className="stack">
          <Cards blocks={beside} />
        </div>
      )}
    </div>
  );
  return (
    <>
      <Title text={screen.title} from={from} panel={panel} />
      {screen.form === undefined ? (
        body
      ) : (
        <Form start={screen.form} blocks={screen.blocks}>
          {body}
        </Form>
      )}
    </>
  );
}

/** The screen's heading. A new screen is told to a screen reader by going to it. */
export function Title({ text, from, panel }: { text: string; from?: MenuItem | undefined; panel: string }) {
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
      <h1 ref={heading} tabIndex={-1}>
        {text}
      </h1>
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
