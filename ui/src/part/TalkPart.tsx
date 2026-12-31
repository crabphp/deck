import { Icons } from '../Marks';
import { Trouble } from '../parts/Trouble';
import type { Message, Talk, TalkBlock } from '../protocol';
import { Coming, Filled, useFilled } from './Filled';
import { More } from './More';
import { Part } from './Part';

export function TalkPart({ block }: { block: TalkBlock }) {
  return (
    <Part block={block} guess={block.height ?? 180} bones={<Coming title={block.title} className="talk" />}>
      <Asked block={block} />
    </Part>
  );
}

function Asked({ block }: { block: TalkBlock }) {
  const asked = useFilled<Talk>(block);
  const { answer, error } = asked;
  if (answer === null && error === null) return <Coming title={block.title} className="talk" />;
  return (
    <Icons icons={answer?.icons}>
      <Filled block={block} asked={asked} tools={block.more !== undefined && <More block={block} />} className="talk">
        {answer === null || answer.messages.length === 0 ? (
          <Trouble mark="empty" title={answer?.empty ?? 'Nobody has written yet'} />
        ) : (
          <ol className="messages">
            {answer.messages.map((message, index) => (
              <One key={index} message={message} />
            ))}
          </ol>
        )}
      </Filled>
    </Icons>
  );
}

function One({ message: { who, text, at, tip, picture, ours } }: { message: Message }) {
  return (
    <li className={ours === true ? 'ours' : ''}>
      {picture === undefined ? (
        <span className="initial" aria-hidden="true">
          {[...who][0]?.toUpperCase()}
        </span>
      ) : (
        <img className="face" src={picture} alt="" />
      )}
      <div>
        <p className="by">
          <strong>{who}</strong>
          {at !== undefined && <span {...(tip === undefined ? {} : { 'data-tip': tip, tabIndex: 0 })}>{at}</span>}
        </p>
        <p className="said">{text}</p>
      </div>
    </li>
  );
}
