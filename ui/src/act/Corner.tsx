import { useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { MarkOf } from '../Marks';
import { told, untell, type Told } from '../parts/told';
import { runs, unfollow, type Going } from './runs';

const STAYS = 6000;

/** What was done, and what still goes on: in a corner, over every screen, and read out as it comes. */
export function Corner() {
  const all = useSyncExternalStore(told.subscribe, told.snapshot);
  const going = useSyncExternalStore(runs.subscribe, runs.snapshot);
  return (
    <div className="corner">
      {going.map((one) => (
        <Goes key={one.id} going={one} />
      ))}
      {/* It is always in the page, as only what comes into a part that is there already is read out. */}
      <div role="status" className="told">
        {all.map((one) => (
          <Says key={one.id} told={one} />
        ))}
      </div>
    </div>
  );
}

/** Whether the time to go has passed. It stands still while someone points at it or stands in it. */
function useGoing(stays: boolean, gone: () => void) {
  const [held, setHeld] = useState(false);
  const end = useRef(gone);
  end.current = gone;
  useEffect(() => {
    if (stays || held) return;
    const timer = setTimeout(() => end.current(), STAYS);
    return () => clearTimeout(timer);
  }, [stays, held]);
  return {
    onPointerEnter: () => setHeld(true),
    onPointerLeave: () => setHeld(false),
    onFocus: () => setHeld(true),
    onBlur: () => setHeld(false),
  };
}

function Says({ told: { id, text, tone, failed } }: { told: Told }) {
  // What went wrong stays until it has been read and sent away.
  const hold = useGoing(tone === 'bad', () => untell(id));
  return (
    <div className={`tells ${tone}`} {...hold}>
      <MarkOf mark={tone === 'good' ? 'yes' : 'warning'} />
      <div>
        <p>{text}</p>
        {failed !== undefined && <Failed rows={failed} />}
      </div>
      <Close label="Close the message" close={() => untell(id)} />
    </div>
  );
}

function Goes({ going: { id, run, error } }: { going: Going }) {
  const isOver = run?.ended === true;
  const failures = run?.failures ?? 0;
  const hold = useGoing(!isOver || failures > 0, () => unfollow(id));
  const title = run?.title ?? 'Starting';
  return (
    <div className={`tells runs ${isOver ? (failures > 0 ? 'bad' : 'good') : ''}`} role="group" aria-label={title} {...hold}>
      {isOver ? <MarkOf mark={failures > 0 ? 'warning' : 'yes'} /> : <span className="spin" />}
      <div>
        <p>
          <strong>{title}</strong>
        </p>
        {run !== null && (
          <>
            {!isOver && <progress max={Math.max(1, run.total)} value={run.done} aria-label={`${title}: how far it is`} />}
            <p className="muted">
              {isOver ? `${run.done - failures} of ${run.total} done` : `${run.done} of ${run.total}`}
              {failures > 0 && `, ${failures} failed`}
            </p>
          </>
        )}
        {error !== null && !isOver && <p className="muted">It is not known how far it is. {error}</p>}
        {run !== null && run.failed.length > 0 && <Failed rows={run.failed.map(({ title: who, message }) => ({ who, message }))} all={failures} />}
        <span className="sr-only" role="status">
          {isOver ? `${title} has ended: ${run.done - failures} of ${run.total} done${failures > 0 ? `, ${failures} failed` : ''}` : ''}
        </span>
      </div>
      <Close label={isOver ? 'Close the message' : `Hide ${title}. It goes on.`} close={() => unfollow(id)} />
    </div>
  );
}

function Failed({ rows, all = rows.length }: { rows: { who: string; message: string }[]; all?: number }) {
  return (
    <details open={rows.length < 4}>
      <summary>What failed, and why</summary>
      <ul>
        {rows.map(({ who, message }, index) => (
          <li key={index}>
            <strong>{who}</strong> {message}
          </li>
        ))}
        {all > rows.length && <li>And {all - rows.length} more.</li>}
      </ul>
    </details>
  );
}

function Close({ label, close }: { label: string; close: () => void }) {
  return (
    <button type="button" className="plain" aria-label={label} onClick={close}>
      <MarkOf mark="close" />
    </button>
  );
}
