import { go, goOn, href } from '../address';
import { askAllAgain } from '../answer';
import { root } from '../api';
import { tell } from '../parts/told';
import type { Act, At, Done } from '../protocol';
import { follow } from './runs';

/** Whose actions they are: a resource's or a page's, or those of a list inside one of its screens. */
export interface Place {
  resource?: string;
  page?: string;
  owner?: string;
  part?: string;
  /** What the page is narrowed by, by the filters' names. */
  on?: Record<string, string>;
}

/** A place in an address or in a form with a file, where an object is written as on[name]. */
export function saysPlace(place: Place & { key?: string; action?: string; at?: At }): Record<string, string> {
  const { on = {}, ...rest } = place;
  return { ...(rest as Record<string, string>), ...Object.fromEntries(Object.entries(on).map(([name, value]) => [`on[${name}]`, value])) };
}

/** What an action is done to, and what it is called when it has to be named. */
export interface Target {
  key: string;
  name: string;
}

export interface Asking {
  act: Act;
  at: At;
  targets: Target[];
}

/** An address as PHP says it: under the panel, or a whole one elsewhere. */
export const isElsewhere = (to: string): boolean => /^([a-z][a-z0-9+.-]*:|\/\/)/i.test(to);

/** One that begins with the panel's own path already is taken as it is. */
export const withinPanel = (to: string): string => (root() !== '/' && to.startsWith(root()) ? to.slice(root().length - 1) : to);
export const addressOf = (to: string): string => (isElsewhere(to) ? to : href(withinPanel(to)));

/**
 * Says how it went, and brings what is seen up to date.
 *
 * @param isOver Whether the screen it was done on is over with it, as a form is once it is saved.
 */
export function finish(done: Done, isOver = false): void {
  const failed = done.failed?.map(({ title, message }) => ({ who: title, message }));
  const hasFailed = failed !== undefined && failed.length > 0;
  if (done.run !== undefined) follow(done.run);
  // How far it is says more than that it has begun.
  else if (done.message !== undefined || hasFailed) tell(done.message ?? 'It could not be done.', hasFailed ? 'bad' : 'good', failed);
  askAllAgain();
  if (done.to === undefined) return;
  if (isElsewhere(done.to)) location.assign(done.to);
  else (isOver ? goOn : go)(withinPanel(done.to));
}
