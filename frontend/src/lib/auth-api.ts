export type ApiError = { code?: string; message?: string; fields?: Record<string, string> };
export type ApiResult = { ok: boolean; status: number; body: Record<string, unknown>; error?: ApiError };

export async function csrfToken(signal?: AbortSignal) {
  const challenge = await fetch('/api/auth/csrf', { credentials: 'same-origin', cache: 'no-store', signal });
  if (!challenge.ok) throw new Error('CSRF challenge unavailable');
  const result = await challenge.json();
  return result.csrfToken as string;
}

export async function postJson(path: string, data: Record<string, unknown>): Promise<ApiResult> {
  const response = await fetch(path, {
    method: 'POST',
    credentials: 'same-origin',
    cache: 'no-store',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': await csrfToken() },
    body: JSON.stringify(data),
  });
  const body = await response.json().catch(() => ({}));
  return { ok: response.ok, status: response.status, body, error: body.error as ApiError | undefined };
}

export async function submitCredentials(path: '/api/auth/login' | '/api/auth/register', form: HTMLFormElement) {
  return postJson(path, Object.fromEntries(new FormData(form)));
}

/** Reads the one-time token from the link's fragment and removes it from the address bar and history. */
export function takeLinkToken(): string {
  const token = new URLSearchParams(window.location.hash.slice(1)).get('token') ?? '';
  if (window.location.hash) history.replaceState(null, '', window.location.pathname);
  return /^[a-f0-9]{64}$/.test(token) ? token : '';
}

export function resendVerification(email: string) {
  return postJson('/api/auth/email-verification/resend', { email });
}

export function rateLimitMessage(result: ApiResult) {
  return result.status === 429 ? 'Hiciste demasiadas solicitudes. Espera un momento e intenta de nuevo.' : undefined;
}
