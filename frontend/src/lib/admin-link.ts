/** Adds the admin destination for administrators only; for everyone else it is absent from the DOM. */
export function syncAdminLink(isAdmin: boolean) {
  const existing = document.querySelector('.private-destinations a[href="/admin"]');
  if (!isAdmin) return existing?.remove();
  const list = document.querySelector('.private-destinations');
  if (existing || !list) return;
  const link = document.createElement('a');
  link.href = '/admin';
  link.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6zM9 12l2 2 4-4"/></svg><span>Admin</span>';
  // Short visible label so five destinations fit at 360 px; the accessible name stays the full word.
  link.setAttribute('aria-label', 'Administración');
  if (location.pathname.startsWith('/admin')) link.setAttribute('aria-current', 'page');
  list.append(link);
}

/** Asks the session endpoint who is signed in; any failure leaves the link absent. */
export async function showAdminLinkForAdmins() {
  try {
    const response = await fetch('/api/auth/session', { cache: 'no-store' });
    if (!response.ok) return syncAdminLink(false);
    const { user } = await response.json();
    syncAdminLink(user?.isAdmin === true);
  } catch {
    syncAdminLink(false);
  }
}
