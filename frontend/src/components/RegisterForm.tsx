import { useEffect, useRef, useState, type FormEvent } from 'react';

import AuthField from './AuthField';
import ResendVerification from './ResendVerification';
import { rateLimitMessage, submitCredentials, type ApiError } from '../lib/auth-api';

export default function RegisterForm() {
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<ApiError>();
  const [registeredEmail, setRegisteredEmail] = useState<string>();
  const confirmation = useRef<HTMLHeadingElement>(null);

  useEffect(() => { if (registeredEmail) confirmation.current?.focus(); }, [registeredEmail]);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending) return;
    const form = event.currentTarget;
    setPending(true);
    setError(undefined);
    try {
      const result = await submitCredentials('/api/auth/register', form);
      if (result.ok) {
        setRegisteredEmail(String(result.body.email ?? new FormData(form).get('email')));
        return;
      }
      setError(rateLimitMessage(result) ? { message: rateLimitMessage(result) } : result.error);
      const firstField = Object.keys(result.error?.fields ?? {})[0];
      if (firstField) (form.elements.namedItem(firstField) as HTMLInputElement | null)?.focus();
    } catch {
      setError({ message: 'No se pudo enviar el registro. Intenta de nuevo.' });
    } finally {
      setPending(false);
    }
  }

  if (registeredEmail) {
    return <div className="auth-confirmation">
      <h2 ref={confirmation} tabIndex={-1}>Revisa tu correo</h2>
      <p>Te enviamos un enlace a <strong>{registeredEmail}</strong> para confirmar tu cuenta. Vence en 24 horas.</p>
      <p className="auth-hint">Si no lo ves en unos minutos, revisa la carpeta de spam o pide otro.</p>
      <ResendVerification email={registeredEmail} />
    </div>;
  }

  const fields = [
    { name: 'name', label: 'Nombre', type: 'text', autoComplete: 'name', placeholder: 'Tu nombre' },
    { name: 'email', label: 'Correo electrónico', type: 'email', autoComplete: 'email', placeholder: 'tu@correo.com' },
    { name: 'password', label: 'Contraseña', type: 'password', autoComplete: 'new-password', placeholder: '••••••••' },
    { name: 'passwordConfirmation', label: 'Confirma tu contraseña', type: 'password', autoComplete: 'new-password', placeholder: '••••••••' },
  ];

  return <form method="post" onSubmit={submit} aria-busy={pending} noValidate>
    {fields.map(field => <AuthField key={field.name} {...field} error={error?.fields?.[field.name]} />)}
    {error?.message && <p role="alert">{error.message}</p>}
    <button type="submit" className="btn btn-primary" aria-busy={pending} disabled={pending} aria-label={pending ? 'Procesando solicitud' : undefined}>
      {pending ? null : 'Crear cuenta'}
    </button>
  </form>;
}
