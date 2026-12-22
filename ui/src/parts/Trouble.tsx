import type { ReactNode } from 'react';
import { MarkOf } from '../Marks';

/** Says that something is not there, and what can be done about it. */
export function Trouble({
  mark = 'warning',
  title,
  message,
  again,
  children,
}: {
  mark?: 'warning' | 'empty' | 'search';
  title: string;
  message?: string | undefined;
  again?: (() => void) | undefined;
  children?: ReactNode;
}) {
  return (
    <div className="trouble" role={mark === 'warning' ? 'alert' : undefined}>
      <MarkOf mark={mark} />
      <strong>{title}</strong>
      {message !== undefined && <p>{message}</p>}
      {(again !== undefined || children) && (
        <div className="row">
          {again !== undefined && (
            <button type="button" className="button" onClick={again}>
              Try again
            </button>
          )}
          {children}
        </div>
      )}
    </div>
  );
}
