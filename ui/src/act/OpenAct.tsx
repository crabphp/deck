import { useState } from 'react';
import { useAnswer } from '../answer';
import { Blocks, Grid } from '../blocks/Blocks';
import { Form } from '../form/Form';
import type { Act, ActForm } from '../protocol';
import { useActing } from './Acting';
import { saysPlace, type Place, type Target } from './doing';

/** An action whose form stands open at the foot of a row's page. Once it is done it is there anew, for as long as the row has it. */
export function OpenAct(props: { act: Act; targets: Target[]; place: Place }) {
  const [round, setRound] = useState(0);
  return <One key={round} {...props} done={() => setRound(round + 1)} />;
}

function One({ act, targets, place, done }: { act: Act; targets: Target[]; place: Place; done: () => void }) {
  const { send, end } = useActing();
  const asked = { act, at: 'page', targets } as const;
  const query = new URLSearchParams({ ...saysPlace(place), action: act.name, at: 'page', ...(targets[0] === undefined ? {} : { key: targets[0].key }) });
  const { answer, error, again } = useAnswer<ActForm>(`/act?${query}`, () => true);
  if (error !== null) {
    return (
      <div className="composer">
        <p className="note red" role="alert">
          {error.message}{' '}
          <button type="button" className="link" onClick={() => again()}>
            Try again
          </button>
        </p>
      </div>
    );
  }
  if (answer === null) return <div className="composer" aria-busy="true" />;
  return (
    <section className="composer" aria-label={act.label}>
      <Form
        isBare
        start={answer.form}
        blocks={answer.blocks}
        color={answer.color ?? act.color}
        save={({ values, once }) => send(asked, { values, once })}
        done={(said) => {
          done();
          end(asked, said);
        }}
        cancel={() => {}}
      >
        <Grid columns={1}>
          <Blocks blocks={answer.blocks} />
        </Grid>
      </Form>
    </section>
  );
}
