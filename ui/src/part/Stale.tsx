import { MarkOf } from '../Marks';

/** Says that what is seen could not be brought up to date. It takes no room of its own, so that nothing moves for it. */
export function Stale({ message, again }: { message: string | null; again: () => void }) {
  return (
    <span role="status" className="stale">
      {message !== null && (
        <button type="button" className="plain" data-tip={`Not up to date. ${message}\nPress to try again.`} onClick={() => again()}>
          <MarkOf mark="warning" />
          <span className="sr-only">Not up to date. {message} Try again</span>
        </button>
      )}
    </span>
  );
}
