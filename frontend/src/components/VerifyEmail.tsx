import { useEffect, useRef, useState, type FormEvent } from 'react';

import AuthField from './AuthField';
import ResendVerification from './ResendVerification';
import { postJson, takeLinkToken } from '../lib/auth-api';

type State = 'checking' | 'verified' | 'invalid' | 'failed';

/** Spends the link's token with a POST, never on page load by a mail scanner's GET. */
export default function VerifyEmail() {
  const [state, setState] = useState<State>('checking');
  const [email, setEmail] = useState<string>();
  const started = useRef(false);

  async function confirm(token: string) {
    setState('checking');
    try {
      const result = await postJson('/api/auth/email-verification', { token });
      setState(result.ok ? 'verified' : result.error?.code === 'invalid_token' ? 'invalid' : 'failed');
    } catch {
      setState('failed');
    }
  }

  useEffect(() => {
    if (started.current) return;
    started.current = true;
    const token = takeLinkToken();
    if (token) void confirm(token);
    else setState('invalid');
  }, []);

  function askForLink(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const value = String(new FormData(event.currentTarget).get('email') ?? '').trim();
    if (value) setEmail(value);
  }

  if (state === 'checking') return <p role="status" className="auth-status">Confirmando tu correo…</p>;
  if (state === 'verified') {
    return <div className="auth-confirmation" role="status">
      <h2>Tu correo quedó confirmado</h2>
      <p>Ya puedes usar tu cuenta de Flow Balance.</p>
      <a className="btn btn-primary auth-action" href="/login">Iniciar sesión</a>
    </div>;
  }
  if (state === 'failed') {
    return <div className="auth-confirmation">
      <p role="alert">No se pudo confirmar tu correo. Revisa tu conexión y vuelve a abrir el enlace del correo.</p>
    </div>;
  }
  return <div className="auth-confirmation">
    <h2>El enlace no es válido o ya venció</h2>
    <p>Los enlaces de confirmación duran 24 horas y sirven una sola vez. Si ya confirmaste tu correo, <a href="/login">inicia sesión</a>.</p>
    {email
      ? <ResendVerification email={email} />
      : <form onSubmit={askForLink} noValidate>
          <AuthField name="email" label="Correo electrónico" type="email" autoComplete="email" placeholder="tu@correo.com" />
          <button type="submit" className="btn btn-primary">Pedir un enlace nuevo</button>
        </form>}
  </div>;
}
