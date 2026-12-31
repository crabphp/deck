import { linkProps } from '../act/Acts';
import type { PartBlock } from './Part';

/** Where a part leads for the rest of it. */
export function More({ block: { title, more } }: { block: PartBlock }) {
  if (more === undefined) return null;
  return (
    <a className="link more" {...linkProps(more.link)}>
      {more.label}
      <span className="sr-only">: {title}</span>
    </a>
  );
}
