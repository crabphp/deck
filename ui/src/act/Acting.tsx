import { createContext, use, useEffect, useRef, useState, type ReactNode } from 'react';
import { letGo } from '../address';
import { askAllAgain, useAnswer } from '../answer';
import { ApiError, Dropped, once, said, send } from '../api';
import { Form, type Saved } from '../form/Form';
import { Blocks, Grid } from '../blocks/Blocks';
import { Dialog } from '../parts/Dialog';
import { tell } from '../parts/told';
import { Trouble } from '../parts/Trouble';
import type { Act, ActForm, ActNow, At, Done } from '../protocol';
import { finish, saysPlace, type Asking, type Place, type Target } from './doing';

export type Body = Pick<ActNow, 'values' | 'once'>;

interface Acting {
  start: (act: Act, at: At, targets: Target[]) => void;
  /** What is being done now without a dialog of its own: the action's name and the rows' keys. */
  busy: string | null;
  /** Does what one has filled in where it stands, and says how it went. */
  send: (asked: Asking, body: Body) => Promise<Done>;
  end: (asked: Asking, answer: Done) => void;
}

/** It is not the connection and not what was written: things are not as they were shown, and are to be shown anew. */
const isRefused = (failure: unknown): boolean => failure instanceof ApiError && !failure.passing && failure.status !== 422;

const ActingContext = createContext<Acting | null>(null);

export function useActing(): Acting {
  const acting = use(ActingContext);
  if (acting === null) throw new Error('An action stands on a screen or in a list.');
  return acting;
}

export const busyName = (act: Act, at: At, targets: Target[]): string => `${at} ${act.name} ${targets.map(({ key }) => key).join(' ')}`;

/**
 * Around everything that can be acted on in one place. It has the one dialog
 * that may be open, so an action goes on although its button is gone.
 *
 * @param done Called after it was done, also when some rows failed.
 */
export function Acting({ place, done, children }: { place: Place; done?: ((asked: Asking, answer: Done) => void) | undefined; children: ReactNode }) {
  const [open, setOpen] = useState<Asking | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  // Two presses come before the first of them is drawn.
  const isBusy = useRef(false);
  const act = async (asked: Asking, body: Body): Promise<Done> => {
    const { act: { name: action }, at, targets } = asked;
    const now: ActNow = { ...place, action, at, keys: targets.map(({ key }) => key), ...body };
    return send<Done>('/act', 'POST', now);
  };
  const end = (asked: Asking, answer: Done) => {
    setOpen(null);
    // A form of what was deleted has nothing left to be saved.
    if (asked.act.name === 'delete' && answer.to !== undefined) letGo();
    finish(answer);
    done?.(asked, answer);
  };
  const start = (which: Act, at: At, targets: Target[]) => {
    const asked = { act: which, at, targets };
    if (which.form === true || which.confirm !== undefined) {
      setOpen(asked);
      return;
    }
    if (isBusy.current) return;
    isBusy.current = true;
    setBusy(busyName(which, at, targets));
    act(asked, { once: once() })
      .then(
        (answer) => end(asked, answer),
        (failure: unknown) => {
          if (failure instanceof Dropped) return;
          tell(`${which.label}: ${said(failure)}`, 'bad');
          if (isRefused(failure)) askAllAgain();
        },
      )
      .finally(() => {
        isBusy.current = false;
        setBusy(null);
      });
  };
  return (
    <ActingContext value={{ start, busy, send: act, end }}>
      {children}
      {open !== null &&
        (open.act.form === true ? (
          <Asked asked={open} place={place} send={(body) => act(open, body)} end={(answer) => end(open, answer)} close={() => setOpen(null)} />
        ) : (
          <Confirmed asked={open} send={(body) => act(open, body)} end={(answer) => end(open, answer)} close={() => setOpen(null)} />
        ))}
    </ActingContext>
  );
}

type Sends = (body: Body) => Promise<Done>;
interface Open {
  asked: Asking;
  send: Sends;
  end: (answer: Done) => void;
  close: () => void;
}

/** A question that needs nothing but a yes. */
function Confirmed({ asked: { act, at, targets }, send: sends, end, close }: Open) {
  const { confirm } = act;
  return (
    <Dialog title={confirm?.title ?? act.label} text={confirm?.text} close={close}>
      <Chosen at={at} targets={targets} said={`${confirm?.title} ${confirm?.text}`} />
      <Yes label={confirm?.button ?? act.label} color={act.color} send={(key) => sends({ once: key })} end={end} close={close} />
    </Dialog>
  );
}

/** What it is done to, by name, unless the question says it: one may have pressed beside the row one meant. */
function Chosen({ at, targets, said: words }: { at: At; targets: Target[]; said: string }) {
  const [first] = targets;
  if (first === undefined || (at !== 'bulk' && (at !== 'row' || words.includes(first.name)))) return null;
  if (at === 'row') {
    return (
      <p className="chosen-names">
        <strong>{first.name}</strong>
      </p>
    );
  }
  const MOST = 6;
  return (
    <p className="chosen-names">
      <strong>{targets.length === 1 ? '1 row:' : `${targets.length} rows:`}</strong> {targets.slice(0, MOST).map(({ name }) => name).join(', ')}
      {targets.length > MOST && ` and ${targets.length - MOST} more`}
    </p>
  );
}

/** Yes and no. What went wrong is said here, and the yes can be pressed again. */
function Yes({ label, color, send: sends, end, close }: { label: string; color: Act['color']; send: (once: string) => Promise<Done>; end: (answer: Done) => void; close: () => void }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  /** It cannot be done, so there is nothing to say yes to. */
  const [isOver, setOver] = useState(false);
  const isBusy = useRef(false);
  const number = useRef(once());
  const yes = async () => {
    if (isBusy.current) return;
    isBusy.current = true;
    setBusy(true);
    setError(null);
    try {
      end(await sends(number.current));
    } catch (failure) {
      if (!isLost(failure)) number.current = once();
      setError(said(failure));
      setBusy(false);
      isBusy.current = false;
      if (isRefused(failure)) {
        setOver(true);
        askAllAgain();
      }
    }
  };
  const isRed = color === 'red';
  return (
    <>
      <div role="alert">{error !== null && <p className="note red">{error}</p>}</div>
      <div className="answers">
        {!isOver && (
          <button type="button" className={`button ${isRed ? 'danger' : 'main'}`} aria-disabled={busy} {...(isRed ? {} : { 'data-first': true })} onClick={() => void yes()}>
            {busy && <span className="spin" />}
            {label}
            {busy && <span className="sr-only">, working</span>}
          </button>
        )}
        {/* Where something is lost the focus starts at the way out. */}
        <button type="button" className="button" {...(isRed ? { 'data-first': true } : {})} ref={(way) => (isOver ? way?.focus() : undefined)} onClick={close}>
          {isOver ? 'OK' : 'Cancel'}
        </button>
      </div>
    </>
  );
}
const isLost = (failure: unknown): boolean => (failure as { status?: number }).status === 0;

/** An action that has to be asked about first: its words may depend on the row, and it may have a form. */
function Asked({ asked, place, send: sends, end, close }: Open & { place: Place }) {
  const { act, at, targets } = asked;
  const [target] = targets;
  const query = new URLSearchParams({ ...saysPlace(place), action: act.name, at, ...(at === 'bulk' || at === 'header' || target === undefined ? {} : { key: target.key }) });
  // Its form is written in once: it is never shown a second time as it was.
  const { answer, error, again } = useAnswer<ActForm>(`/act?${query}`, () => true);
  /** Closes it. The form asks first when something would be lost. */
  const leave = useRef<() => void>(close);
  const ask = () => leave.current();
  const isPast = error !== null && error.status >= 400 && error.status < 500 && error.status !== 429;
  useEffect(() => {
    if (isPast) askAllAgain();
  }, [isPast]);
  if (error !== null) {
    return (
      <Dialog title={act.label} close={close}>
        <Trouble title={error.message} again={error.status === 0 || error.status >= 500 ? again : undefined} />
        <div className="answers">
          <button type="button" className="button" onClick={close}>
            OK
          </button>
        </div>
      </Dialog>
    );
  }
  if (answer === null) {
    return (
      <Dialog key="waiting" title={act.label} ready={false} close={close}>
        <div role="status">
          <span className="sr-only">Loading</span>
          <span className="bone wide" />
          <span className="bone" />
        </div>
      </Dialog>
    );
  }
  const hasFields = answer.blocks.length > 0;
  return (
    <Dialog key="there" title={answer.title} text={answer.text} wide={isWide(answer)} close={ask}>
      <Chosen at={at} targets={targets} said={`${answer.title} ${answer.text}`} />
      {hasFields ? (
        <Form
          start={answer.form}
          blocks={answer.blocks}
          color={answer.color ?? act.color}
          save={({ values, once: key }: Saved) => sends({ values, once: key })}
          done={end}
          cancel={close}
          leave={leave}
        >
          <Grid columns={1}>
            <Blocks blocks={answer.blocks} />
          </Grid>
        </Form>
      ) : (
        <Yes label={answer.button} color={answer.color ?? act.color} send={(key) => sends({ values: {}, once: key })} end={end} close={close} />
      )}
    </Dialog>
  );
}

/** Words and rows of fields want more room than a reason does. */
const isWide = ({ blocks }: ActForm): boolean => {
  const all = (list: ActForm['blocks']): ActForm['blocks'] => list.flatMap((block) => ('in' in block ? [block, ...all(block.in)] : [block]));
  return all(blocks).some(({ is }) => is === 'markdown' || is === 'repeater' || is === 'columns' || is === 'section') || all(blocks).length > 6;
};
