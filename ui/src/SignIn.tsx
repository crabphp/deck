import { useEffect, useRef, useState, type FormEvent } from 'react';
import { ask, said } from './api';
import type { Panel } from './protocol';
import { Sign } from './Frame';

/** @param again Whether a session ended while the panel was open; what was open comes back after it. */
export function SignIn({ name, again, enter }: { name: string; again: boolean; enter: (panel: Panel) => void }) {
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const who = useRef<HTMLInputElement>(null);
  const password = useRef<HTMLInputElement>(null);
  useEffect(() => {
    const title = document.title;
    const stood = document.activeElement;
    document.title = `Sign in · ${name}`;
    who.current?.focus();
    return () => {
      document.title = title;
      // Once the page is seen again, whoever was writing in it writes on.
      if (stood instanceof HTMLElement) setTimeout(() => stood.focus());
    };
  }, [name]);
  const send = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (busy) return;
    const given = { name: who.current?.value ?? '', password: password.current?.value ?? '' };
    const missing = given.name.trim() === '' ? who : given.password === '' ? password : null;
    if (missing !== null) {
      setError(missing === who ? 'Write your name.' : 'Write your password.');
      missing.current?.focus();
      return;
    }
    setBusy(true);
    setError(null);
    try {
      enter(await ask<Panel>('/session', { body: given }));
    } catch (failure) {
      setBusy(false);
      setError(said(failure));
      password.current?.focus();
      password.current?.select();
    }
  };
  return (
    <main className="door">
      <div>
        <p className="name">
          <Sign />
          {name}
        </p>
        <form className="card" noValidate onSubmit={(event) => void send(event)}>
          <h1>Sign in</h1>
          {again && <p>You were signed out. Sign in and go on where you were.</p>}
          <div role="alert">{error !== null && <p className="note red">{error}</p>}</div>
          <div className="field">
            <label htmlFor="sign-in-name">Name</label>
            <input ref={who} id="sign-in-name" className="input" name="name" autoComplete="username" autoCapitalize="none" spellCheck={false} aria-required />
          </div>
          <div className="field">
            <label htmlFor="sign-in-password">Password</label>
            <input ref={password} id="sign-in-password" className="input" name="password" type="password" autoComplete="current-password" aria-required />
          </div>
          <button className="button main" aria-disabled={busy}>
            {busy ? 'Signing in…' : 'Sign in'}
          </button>
        </form>
      </div>
    </main>
  );
}
