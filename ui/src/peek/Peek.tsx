import { useEffect, useRef, type ReactNode } from 'react';
import { linkTo } from '../address';
import { MarkOf } from '../Marks';
import type { List, Row } from '../protocol';
import { Screen } from '../Screen';

interface Props {
  /** The row's own page. */
  path: string;
  /** What one row is called: "Player". */
  name: string;
  /** The row as it is in the list; there is none when it is on another page. */
  row: Row | undefined;
  list: List;
  step: (by: number) => void;
  canStep: { back: boolean; on: boolean };
  close: () => void;
  /** Whether it lies over the list, as there is no room beside it. */
  isOver: boolean;
}

/**
 * A look at one row beside its list, which stays as it is. All of the row's
 * page is in it, and what can be done to the row; the next row is a key away.
 */
export function Peek({ path, name, row, list, step, canStep, close, isOver }: Props) {
  const box = useRef<HTMLElement>(null);
  const key = decodeURIComponent(path.split('/').at(-1) ?? '');
  // Over the list it is all there is to see, and is gone to. Beside it whoever goes through the rows stays among them.
  useEffect(() => {
    const isAmong = document.activeElement?.closest('.list, .peek') != null;
    if (isOver || !isAmong) box.current?.focus({ preventScroll: true });
  }, []);
  return (
    <aside ref={box} tabIndex={-1} className={`peek ${isOver ? 'over' : ''}`} aria-label={`${name} ${key}`}>
      <div className="peek-top">
        <span>
          {name} {key}
        </span>
        <Button label={`Previous ${name.toLowerCase()}`} hint="K" off={!canStep.back} press={() => step(-1)}>
          <MarkOf mark="more" />
        </Button>
        <Button label={`Next ${name.toLowerCase()}`} hint="J" off={!canStep.on} press={() => step(1)}>
          <MarkOf mark="chevron" />
        </Button>
        <a className="plain" {...linkTo(path)} aria-label="Open the whole page" data-tip="Open the whole page">
          <MarkOf mark="open" />
        </a>
        <Button label="Close" hint="Esc" off={false} press={close}>
          <MarkOf mark="close" />
        </Button>
      </div>
      <Screen path={path} from={undefined} panel="" peek={{ list, row }} />
    </aside>
  );
}

function Button({ label, hint, off, press, children }: { label: string; hint: string; off: boolean; press: () => void; children: ReactNode }) {
  return (
    <button type="button" className="plain" aria-label={label} data-tip={`${label}  ${hint}`} aria-disabled={off} onClick={() => off || press()}>
      {children}
    </button>
  );
}
