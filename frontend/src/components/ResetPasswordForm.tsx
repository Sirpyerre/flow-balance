import { useEffect, useState, type FormEvent } from 'react';

import AuthField from './AuthField';
import { postJson, takeLinkToken, type ApiError } from '../lib/auth-api';

type State = 'loading' | 'form' | 'changed' | 'invalid';

export default function ResetPasswordForm() {
  const [state, setState] = useState<State>('loading');
  const [token, setToken] = useState('');
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<ApiError>();

  useEffect(() => {
    const value = takeLinkToken();
    setToken(value);
    setState(value ? 'form' : 'invalid');
  }, []);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending) return;
    const form = event.currentTarget;
    setPending(true);
    setError(undefined);
    try {
      const data = new FormData(form);
      const result = await postJson('/api/auth/password-reset/confirm', {
        token, password: data.get('password'), passwordConfirmation: data.get('passwordConfirmation'),
      });
      if (result.ok) return setState('changed');
      if (result.error?.code === 'invalid_token') return setState('invalid');
      setError(result.error);
      const firstField = Object.keys(result.error?.fields ?? {})[0];
      if (firstField) (form.elements.namedItem(firstField) as HTMLInputElement | null)?.focus();
    } catch {
      setError({ message: 'No se pudo guardar la contraseña. Intenta de nuevo.' });
    } finally {
      setPending(false);
    }
  }

  if (state === 'loading') return null;
  if (state === 'changed') {
    return <div className="auth-confirmation" role="status">
      <h2>Tu contraseña se actualizó</h2>
      <p>Cerramos las sesiones abiertas en otros dispositivos y te enviamos un aviso por correo.</p>
      <a className="btn btn-primary auth-action" href="/login">Iniciar sesión</a>
    </div>;
  }
  if (state === 'invalid') {
    return <div className="auth-confirmation">
      <h2>El enlace no es válido o ya venció</h2>
      <p>Los enlaces para restablecer la contraseña duran 60 minutos y sirven una sola vez.</p>
      <a className="btn btn-primary auth-action" href="/forgot-password">Pedir un enlace nuevo</a>
    </div>;
  }
  return <form method="post" onSubmit={submit} aria-busy={pending} noValidate>
    <AuthField name="password" label="Nueva contraseña" type="password" autoComplete="new-password" placeholder="••••••••" error={error?.fields?.password} />
    <AuthField name="passwordConfirmation" label="Confirma tu contraseña" type="password" autoComplete="new-password" placeholder="••••••••" error={error?.fields?.passwordConfirmation} />
    {error?.message && !error.fields && <p role="alert">{error.message}</p>}
    <button type="submit" className="btn btn-primary" aria-busy={pending} disabled={pending} aria-label={pending ? 'Procesando solicitud' : undefined}>
      {pending ? null : 'Guardar contraseña'}
    </button>
  </form>;
}
