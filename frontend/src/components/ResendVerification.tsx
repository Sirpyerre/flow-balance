import { useState } from 'react';

import { rateLimitMessage, resendVerification } from '../lib/auth-api';

interface Props { email: string; label?: string }

/** Asks for a new confirmation link; the answer is the same whether or not the address has a pending account. */
export default function ResendVerification({ email, label = 'Reenviar enlace' }: Props) {
  const [pending, setPending] = useState(false);
  const [status, setStatus] = useState<string>();
  const [error, setError] = useState<string>();

  async function resend() {
    if (pending) return;
    setPending(true);
    setStatus(undefined);
    setError(undefined);
    try {
      const result = await resendVerification(email);
      if (result.ok) setStatus(String(result.body.message ?? 'Te enviamos un enlace nuevo.'));
      else setError(rateLimitMessage(result) ?? result.error?.fields?.email ?? result.error?.message ?? 'No se pudo reenviar el enlace.');
    } catch {
      setError('No se pudo reenviar el enlace. Intenta de nuevo.');
    } finally {
      setPending(false);
    }
  }

  return <div className="auth-resend">
    <button type="button" className="btn" onClick={resend} disabled={pending} aria-busy={pending}>
      {pending ? 'Enviando…' : label}
    </button>
    <p role="status" className="auth-status">{status}</p>
    {error && <p role="alert">{error}</p>}
  </div>;
}
