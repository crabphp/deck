import { useEffect, useState } from 'react';
import { go, useAddress } from './address';
import { ApiError, ask } from './api';
import { Frame } from './Frame';
import type { Panel } from './protocol';
import { BeforeLists, Screen } from './Screen';

export function App() {
  const address = useAddress();
  const [panel, setPanel] = useState<Panel | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    ask<Panel>('/panel').then(setPanel, (failure: unknown) => {
      setError(failure instanceof ApiError ? failure.message : 'Something went wrong.');
    });
  }, []);
  const first = panel?.menu[0]?.to;
  useEffect(() => {
    if (address === '/' && first !== undefined) go(first, true);
  }, [address, first]);
  if (error !== null) {
    return (
      <main className="page">
        <h1>Not shown</h1>
        <p className="note danger" role="alert">
          {error}
        </p>
      </main>
    );
  }
  if (panel === null) return <span className="spinner" role="status" aria-label="Loading" />;
  return (
    <Frame panel={panel} address={address}>
      <At key={address} address={address} panel={panel} />
    </Frame>
  );
}

function At({ address, panel }: { address: string; panel: Panel }) {
  if (address === '/') return panel.menu.length === 0 ? <p className="empty">There is nothing here for you yet.</p> : null;
  const [, kind, , key] = address.split('/');
  if (kind === 'r' && key === undefined) {
    const label = panel.menu.find((item) => item.to === address)?.label ?? 'Not shown';
    return <BeforeLists to={address} label={label} panel={panel.name} />;
  }
  return <Screen address={address} panel={panel.name} />;
}
