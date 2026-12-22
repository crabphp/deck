import { useEffect, useRef, useState, type FormEvent } from 'react';
import { go } from './address';
import { ApiError, ask } from './api';
import { Blocks } from './blocks/Blocks';
import { Form } from './form/Form';
import type { Screen as Answer } from './protocol';

/** Asks for one screen and draws it. It is made anew for each address, so no answer is drawn at another. */
export function Screen({ address, panel }: { address: string; panel: string }) {
  const [answer, setAnswer] = useState<Answer | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [tries, setTries] = useState(0);
  useEffect(() => {
    const asking = new AbortController();
    ask<Answer>(address, { signal: asking.signal }).then(
      (screen) => {
        if (!asking.signal.aborted) setAnswer(screen);
      },
      (failure: unknown) => {
        if (!asking.signal.aborted) setError(failure instanceof ApiError ? failure.message : 'Something went wrong.');
      },
    );
    return () => asking.abort();
  }, [address, tries]);
  if (error !== null) {
    return (
      <>
        <Title text="Not shown" panel={panel} />
        <div className="note danger" role="alert">
          <p>
            Error. {error}{' '}
            <button
              type="button"
              onClick={() => {
                setError(null);
                setTries(tries + 1);
              }}
            >
              Try again
            </button>
          </p>
        </div>
      </>
    );
  }
  if (answer === null) return <span className="spinner" role="status" aria-label="Loading" />;
  return <Drawn screen={answer} panel={panel} />;
}

export function Drawn({ screen, panel }: { screen: Answer; panel: string }) {
  const beside = screen.blocks.filter((block) => block.is === 'aside');
  const main = screen.blocks.filter((block) => block.is !== 'aside');
  const body = (
    <div className={beside.length === 0 ? '' : 'beside'}>
      <div>
        <Blocks blocks={main} />
      </div>
      {beside.length > 0 && (
        <div>
          <Blocks blocks={beside} />
        </div>
      )}
    </div>
  );
  return (
    <>
      <Title text={screen.title} panel={panel} />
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
export function Title({ text, panel }: { text: string; panel: string }) {
  const heading = useRef<HTMLHeadingElement>(null);
  useEffect(() => {
    document.title = `${text} · ${panel}`;
    if (document.activeElement === null || document.activeElement === document.body || document.activeElement.closest('nav')) {
      heading.current?.focus({ preventScroll: true });
    }
  }, [text, panel]);
  return (
    <h1 ref={heading} tabIndex={-1}>
      {text}
    </h1>
  );
}

/** Stands where a resource's list will: a row is opened by its key until there is one. */
export function BeforeLists({ to, label, panel }: { to: string; label: string; panel: string }) {
  const open = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const key = String(new FormData(event.currentTarget).get('key') ?? '').trim();
    if (key !== '') go(`${to}/${encodeURIComponent(key)}`);
  };
  return (
    <>
      <Title text={label} panel={panel} />
      <form onSubmit={open}>
        <div className="field key">
          <label htmlFor="key">Key</label>
          <div className="input-group">
            <input id="key" name="key" autoComplete="off" placeholder="1" aria-describedby="key-help" />
            <button>Open</button>
          </div>
          <small id="key-help">The list comes with the next step. Until then a row is opened by its key.</small>
        </div>
      </form>
    </>
  );
}
