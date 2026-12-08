import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, type Page } from '@playwright/test';

// The local API (APP_ENV=development or testing) writes each email as JSON here instead of sending it.
const mailDirectory = join(import.meta.dirname, '..', '..', '..', 'data', 'mail');

type Message = { to: string; subject: string; text: string };

export function messagesTo(email: string): Message[] {
  let files: string[] = [];
  try {
    files = readdirSync(mailDirectory).filter(name => name.endsWith('.json')).sort().reverse();
  } catch {
    return [];
  }
  return files
    .map(name => JSON.parse(readFileSync(join(mailDirectory, name), 'utf8')) as Message)
    .filter(message => message.to.toLowerCase() === email.trim().toLowerCase());
}

/** The newest link to `path` (/verify-email or /reset-password) mailed to `email`, as path and fragment. */
export async function mailedLink(email: string, path: '/verify-email' | '/reset-password') {
  let link = '';
  await expect.poll(() => {
    for (const message of messagesTo(email)) {
      const match = message.text.match(new RegExp(`${path}#token=[a-f0-9]{64}`));
      if (match) return (link = match[0]);
    }
    return '';
  }, { message: `a ${path} link mailed to ${email}` }).not.toBe('');
  return link;
}

/**
 * Submits the filled registration form, follows the mailed confirmation link and logs in, the way a person would.
 * Ends on the dashboard, like the registration did before email confirmation existed.
 */
export async function createAccount(page: Page) {
  const email = await page.getByLabel('Correo electrónico').inputValue();
  const password = await page.getByLabel('Contraseña', { exact: true }).inputValue();
  await page.getByRole('button', { name: 'Crear cuenta' }).click();
  await expect(page.getByRole('heading', { name: 'Revisa tu correo' })).toBeVisible();
  await page.goto(await mailedLink(email, '/verify-email'));
  await expect(page.getByRole('heading', { name: 'Tu correo quedó confirmado' })).toBeVisible();
  await page.getByRole('link', { name: 'Iniciar sesión' }).last().click();
  await page.getByLabel('Correo electrónico').fill(email);
  await page.getByLabel('Contraseña', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();
  // Argon2id hashing makes login slow when the suite runs in parallel.
  await expect(page).toHaveURL(/\/dashboard$/, { timeout: 15_000 });
  return { email, password };
}
