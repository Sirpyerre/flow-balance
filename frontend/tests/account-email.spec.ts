import { randomUUID } from 'node:crypto';
import { expect, test, type Page } from '@playwright/test';
import { createAccount, mailedLink, messagesTo } from './helpers/account-mail';

const password = 'Account-mail-password-2026!';

async function fillRegistration(page: Page, email: string) {
  await page.goto('/register');
  await page.getByLabel('Nombre', { exact: true }).fill('Cuenta de correo');
  await page.getByLabel('Correo electrónico').fill(email);
  await page.getByLabel('Contraseña', { exact: true }).fill(password);
  await page.getByLabel('Confirma tu contraseña').fill(password);
}

async function logIn(page: Page, email: string, secret: string) {
  await page.goto('/login');
  await page.getByLabel('Correo electrónico').fill(email);
  await page.getByLabel('Contraseña', { exact: true }).fill(secret);
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();
}

async function theme(page: Page, value: 'light' | 'dark') {
  await page.evaluate(v => localStorage.setItem('flow-balance-theme', v), value);
}

test('registration asks to confirm the email, blocks login until then and spends the link once', async ({ page }) => {
  const email = `confirm-${randomUUID()}@example.test`;
  await fillRegistration(page, email);
  await page.getByRole('button', { name: 'Crear cuenta' }).click();
  await expect(page.getByRole('heading', { name: 'Revisa tu correo' })).toBeVisible();
  await expect(page.getByText(email)).toBeVisible();
  await expect(page.getByRole('button', { name: 'Reenviar enlace' })).toBeVisible();

  await logIn(page, email, password);
  await expect(page.getByRole('alert')).toContainText('Confirma tu correo');
  await page.getByRole('button', { name: 'Reenviar enlace de confirmación' }).click();
  await expect(page.getByRole('status').filter({ hasText: 'enlace nuevo' })).toBeVisible();
  await expect(page).toHaveURL(/\/login$/);

  const link = await mailedLink(email, '/verify-email');
  await page.goto(link);
  await expect(page.getByRole('heading', { name: 'Tu correo quedó confirmado' })).toBeVisible();
  expect(new URL(page.url()).hash, 'The token leaves the address bar').toBe('');

  await page.goto('/login');
  await page.goto(link);
  await expect(page.getByRole('heading', { name: 'El enlace no es válido o ya venció' })).toBeVisible();

  await logIn(page, email, password);
  await expect(page.getByRole('heading', { name: 'Tablero' })).toBeVisible();
});

test('password recovery answers the same for any address and replaces the password', async ({ page }) => {
  await fillRegistration(page, `recover-${randomUUID()}@example.test`);
  const { email } = await createAccount(page);
  await page.context().clearCookies();

  const unknown = `nobody-${randomUUID()}@example.test`;
  const answers: string[] = [];
  for (const address of [email, unknown]) {
    await page.goto('/login');
    await page.getByRole('link', { name: '¿Olvidaste tu contraseña?' }).click();
    await page.getByLabel('Correo electrónico').fill(address);
    await page.getByRole('button', { name: 'Enviar enlace' }).click();
    await expect(page.getByRole('heading', { name: 'Revisa tu correo' })).toBeVisible();
    answers.push(await page.getByRole('status').innerText());
  }
  expect(answers[0]).toBe(answers[1]);
  expect(messagesTo(unknown)).toHaveLength(0);

  const link = await mailedLink(email, '/reset-password');
  await page.goto(link);
  await page.getByLabel('Nueva contraseña').fill('corta');
  await page.getByLabel('Confirma tu contraseña').fill('corta');
  await page.getByRole('button', { name: 'Guardar contraseña' }).click();
  await expect(page.getByText('Usa una contraseña de 12 a 128 caracteres')).toBeVisible();
  const replacement = 'Una-contraseña-nueva-2026!';
  await page.getByLabel('Nueva contraseña').fill(replacement);
  await page.getByLabel('Confirma tu contraseña').fill(replacement);
  await page.getByRole('button', { name: 'Guardar contraseña' }).click();
  await expect(page.getByRole('heading', { name: 'Tu contraseña se actualizó' })).toBeVisible();
  await expect.poll(() => messagesTo(email)[0]?.subject).toBe('Tu contraseña de Flow Balance cambió');

  // A spent link is only known when it is used: the form answers with the expired state.
  await page.goto('/login');
  await page.goto(link);
  await page.getByLabel('Nueva contraseña').fill(replacement);
  await page.getByLabel('Confirma tu contraseña').fill(replacement);
  await page.getByRole('button', { name: 'Guardar contraseña' }).click();
  await expect(page.getByRole('heading', { name: 'El enlace no es válido o ya venció' })).toBeVisible();
  await logIn(page, email, password);
  await expect(page.getByRole('alert')).toContainText('incorrectos');
  await logIn(page, email, replacement);
  await expect(page.getByRole('heading', { name: 'Tablero' })).toBeVisible();
});

test('the account email screens fit at 360 and 1080 px in both themes', async ({ page }) => {
  await page.goto('/login');
  for (const mode of ['dark', 'light'] as const) {
    await theme(page, mode);
    for (const width of [360, 1080]) {
      await page.setViewportSize({ width, height: 800 });
      for (const [path, heading] of [
        ['/forgot-password', 'Recuperar contraseña'],
        ['/reset-password', 'El enlace no es válido o ya venció'],
        ['/verify-email', 'El enlace no es válido o ya venció'],
      ]) {
        await page.goto(path);
        await expect(page.getByRole('heading', { name: heading })).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), `${path} ${width} ${mode}`).toBe(true);
      }
      await fillRegistration(page, `layout-${randomUUID()}@example.test`);
      await page.getByRole('button', { name: 'Crear cuenta' }).click();
      await expect(page.getByRole('heading', { name: 'Revisa tu correo' })).toBeVisible();
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    }
  }
});
