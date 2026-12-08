import { useState, type FormEvent } from 'react';

import AuthField from './AuthField';
import { postJson, rateLimitMessage, type ApiError } from '../lib/auth-api';

/** The answer is the same whether or not the address has an account. */
export default function ForgotPasswordForm() {
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<ApiError>();
  const [sent, setSent] = useState<string>();

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending) return;
    const form = event.currentTarget;
    setPending(true);
    setError(undefined);
    try {
      const result = await postJson('/api/auth/password-reset', { email: String(new FormData(form).get('email') ?? '') });
      if (result.ok) {
        setSent(String(result.body.message ?? ''));
        return;
      }
      setError(rateLimitMessage(result) ? { message: rateLimitMessage(result) } : result.error);
      if (result.error?.fields?.email) (form.elements.namedItem('email') as HTMLInputElement | null)?.focus();
    } catch {
      setError({ message: 'No se pudo enviar la solicitud. Intenta de nuevo.' });
    } finally {
      setPending(false);
    }
  }

  if (sent) {
    return <div className="auth-confirmation" role="status">
      <h2>Revisa tu correo</h2>
      <p>{sent}</p>
      <p className="auth-hint">El enlace vence en 60 minutos. Si no llega, revisa la carpeta de spam.</p>
    </div>;
  }

  return <form method="post" onSubmit={submit} aria-busy={pending} noValidate>
    <AuthField name="email" label="Correo electrónico" type="email" autoComplete="email" placeholder="tu@correo.com" error={error?.fields?.email} />
    {error?.message && !error.fields && <p role="alert">{error.message}</p>}
    <button type="submit" className="btn btn-primary" aria-busy={pending} disabled={pending} aria-label={pending ? 'Procesando solicitud' : undefined}>
      {pending ? null : 'Enviar enlace'}
    </button>
  </form>;
}
