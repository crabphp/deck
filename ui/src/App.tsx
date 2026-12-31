import { Component, useEffect, useRef, useState, useSyncExternalStore, type ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { forgetAddresses, go, here, usePath } from './address';
import { followAgain, unfollowAll } from './act/runs';
import { forgetAnswers, useVersion } from './answer';
import { ask, root, said } from './api';
import { Frame } from './Frame';
import { ListScreen } from './list/ListScreen';
import type { Panel } from './protocol';
import { Icons } from './Marks';
import { Page, Screen } from './Screen';
import { begun, isEnded, isOf, subscribe } from './session';
import { SignIn } from './SignIn';
import { untellAll } from './parts/told';
import { Trouble } from './parts/Trouble';

/** PHP writes the panel's name in the page, so it is known before anyone has signed in. */
const NAME = document.title;
const DOOR = '/sign-in';
/** The numbers in the menu are asked for again while someone moves about, but not at every step. */
const STALE = 30_000;

export function App() {
  const path = usePath();
  const [panel, setPanel] = useState<Panel | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [tries, setTries] = useState(0);
  // Another person starts with nothing of the one before.
  const [person, setPerson] = useState(0);
  const isOut = useSyncExternalStore(subscribe, isEnded);
  const askedAt = useRef(0);

  useEffect(() => {
    const asking = new AbortController();
    askedAt.current = Date.now();
    ask<Panel>('/panel', { signal: asking.signal }).then(
      (answer) => {
        if (!asking.signal.aborted) show(answer);
      },
      (failure: unknown) => {
        if (!asking.signal.aborted) setError(said(failure));
      },
    );
    return () => asking.abort();
  }, [tries, person]);

  const version = useVersion();
  useEffect(() => {
    if (version === 0 || isEnded()) return;
    askedAt.current = Date.now();
    ask<Panel>('/panel').then(show, () => {});
  }, [version]);

  const isIn = panel !== null;
  useEffect(() => {
    if (isIn) followAgain();
  }, [isIn, person]);

  useEffect(() => {
    if (Date.now() - askedAt.current < STALE || isEnded()) return;
    askedAt.current = Date.now();
    // It is only for the numbers: when it fails the menu stays as it is.
    ask<Panel>('/panel').then(show, () => {});
  }, [path]);

  const first = panel?.menu[0]?.to;
  useEffect(() => {
    if (panel === null) {
      if (isOut && path !== DOOR) go(`${DOOR}?to=${encodeURIComponent(here() + location.hash)}`, { replace: true });
    } else if (path === DOOR && !isOut) go(wanted(), { replace: true });
    else if (path === '/' && first !== undefined) go(first, { replace: true });
  }, [path, first, panel, isOut]);

  // Known before anything more is asked: the answer to this is the first that says it.
  const show = (next: Panel) => {
    isOf(next.person.id);
    setPanel(next);
  };
  const enter = (next: Panel) => {
    if (panel !== null && panel.person.id !== next.person.id) {
      forget();
      setPerson(person + 1);
    }
    show(next);
    askedAt.current = Date.now();
    begun();
  };
  const leave = async () => {
    await ask('/session', { method: 'DELETE' });
    isOf(null);
    forget();
    // First nobody, and then the door: with someone still there the door would lead back in.
    // The panel is asked for once more, since one without a sign-in of its own is open still.
    flushSync(() => {
      setPanel(null);
      setPerson(person + 1);
    });
    go(DOOR);
  };

  if (error !== null && panel === null) {
    return (
      <main className="door">
        <div className="card">
          <Trouble
            title="The panel could not be opened"
            message={error}
            again={() => {
              setError(null);
              setTries(tries + 1);
            }}
          />
        </div>
      </main>
    );
  }
  return (
    <>
      {isOut && <SignIn name={panel?.name ?? NAME} again={panel !== null} enter={enter} />}
      {panel !== null && (
        <Icons key={person} icons={panel.icons}>
          {/* What was open stays, unseen, until its person is back. */}
          <div hidden={isOut}>
            <Frame panel={panel} path={path} leave={leave}>
              <Guard key={path}>
                <At path={path} panel={panel} />
              </Guard>
            </Frame>
          </div>
        </Icons>
      )}
      {panel === null && !isOut && (
        <span className="sr-only" role="status">
          Loading
        </span>
      )}
    </>
  );
}

/** What one person did and saw is not for the next. */
function forget(): void {
  forgetAnswers();
  forgetAddresses();
  unfollowAll();
  untellAll();
}

/** Where someone wanted to go before they had to sign in. Only the panel's own screens. */
export function wanted(search: string = location.search): string {
  const to = new URLSearchParams(search).get('to') ?? '/';
  const url = new URL(root() + to.replace(/^\/+/, ''), location.origin);
  const beneath = url.pathname.startsWith(root()) ? url.pathname.slice(root().length) : '';
  return /^[rp]\//.test(beneath) ? `/${beneath}${url.search}${url.hash}` : '/';
}

function At({ path, panel }: { path: string; panel: Panel }) {
  if (path === '/' || path === DOOR) {
    return panel.menu.length === 0 ? <Trouble mark="empty" title="There is nothing here for you yet" /> : null;
  }
  const [, kind, resource, key] = path.split('/');
  const item = panel.menu.find(({ to }) => path === to || path.startsWith(`${to}/`));
  if (kind === 'r' && resource !== undefined && key === undefined) {
    return <ListScreen path={path} label={item?.label} panel={panel.name} />;
  }
  return <Screen path={path} from={item?.to === path ? undefined : item} panel={panel.name} />;
}

/** A mistake in drawing one screen leaves the menu and the others as they are. */
class Guard extends Component<{ children: ReactNode }, { broken: boolean }> {
  override state = { broken: false };

  static getDerivedStateFromError() {
    return { broken: true };
  }

  override render() {
    if (!this.state.broken) return this.props.children;
    return (
      <Page>
        <div className="card">
          <Trouble title="This screen could not be drawn" message="It is a mistake in the panel, not in what you did." again={() => this.setState({ broken: false })} />
        </div>
      </Page>
    );
  }
}
