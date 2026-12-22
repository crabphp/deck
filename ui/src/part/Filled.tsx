import { use, useId, type ReactNode } from 'react';
import { useAnswer, type Asked } from '../answer';
import { Trouble } from '../parts/Trouble';
import { Named } from './Named';
import { useFresh, type PartBlock } from './Part';
import { Stale } from './Stale';
import { WhereContext } from './where';

/** Asks for what a block is filled with. */
export function useFilled<Answer>(block: PartBlock, query = ''): Asked<Answer> {
  const where = use(WhereContext);
  const asked = useAnswer<Answer>(`/part?${where.query}&id=${encodeURIComponent(block.id)}${query === '' ? '' : `&${query}`}`);
  useFresh(asked, block.every);
  return asked;
}

/** The shape of a part that is on its way: its name is known already. */
export function Coming({ title, className = '', children }: { title: string; className?: string; children?: ReactNode }) {
  return (
    <section className={`card filled ${className}`} aria-label={title} aria-busy="true">
      {title !== '' && (
        <div className="head">
          <h2>{title}</h2>
        </div>
      )}
      <div className="body coming">
        <span className="sr-only" role="status">
          Loading
        </span>
        {children}
      </div>
    </section>
  );
}

/** The card around a part that is there. One that could not be had says so alone, and the others stay. */
export function Filled<Answer extends { title: string; text?: string }>({ block, asked, tools, className = '', children }: { block: PartBlock; asked: Asked<Answer>; tools?: ReactNode; className?: string; children: ReactNode }) {
  const id = useId();
  const { answer, error, busy, old, stale, again } = asked;
  const title = answer?.title ?? block.title;
  const text = error === null ? answer?.text : undefined;
  // Numbers may say all by themselves, and then have no head.
  const hasHead = title !== '' || text !== undefined || stale !== null || Boolean(tools);
  return (
    <section className={`card filled ${hasHead ? '' : 'headless'} ${className}`} {...(title === '' ? {} : { 'aria-labelledby': id })} aria-busy={busy}>
      {busy && <div className="busy" />}
      {hasHead && (
        <div className="head">
          <Named id={id} title={title} text={text} />
          <Stale message={stale} again={() => again()} />
          {tools}
        </div>
      )}
      <div className={`body ${old && error === null ? 'old' : ''}`}>{error === null ? children : <Trouble title="This could not be loaded" message={error.message} again={() => again()} />}</div>
    </section>
  );
}
