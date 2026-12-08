import { randomUUID } from 'node:crypto';
import { expect, test, type Page } from '@playwright/test';
import { createAccount } from './helpers/account-mail';

// The API under test must run with ADMIN_EMAILS=$E2E_ADMIN_EMAIL (and a test database).
const adminEmail = process.env.E2E_ADMIN_EMAIL;

async function register(page: Page, name: string, email: string) {
  await page.goto('/register');
  await page.getByLabel('Nombre', { exact: true }).fill(name);
  await page.getByLabel('Correo electrónico').fill(email);
  await page.getByLabel('Contraseña', { exact: true }).fill('Admin-test-password-2026!');
  await page.getByLabel('Confirma tu contraseña').fill('Admin-test-password-2026!');
  await createAccount(page);
  await expect(page.getByRole('heading', { name: 'Tablero' })).toBeVisible();
}

async function theme(page: Page, value: 'light' | 'dark') {
  await page.evaluate(v => localStorage.setItem('flow-balance-theme', v), value);
}

test('the administrator sees metrics and users in both themes at 360 and 1080 px', async ({ page }) => {
  test.skip(!adminEmail, 'Set E2E_ADMIN_EMAIL and run the API with the same ADMIN_EMAILS');
  await register(page, 'Admin de pruebas', adminEmail!);
  const navigation = page.getByRole('navigation', { name: 'Navegación privada' });
  await expect(navigation.getByRole('link', { name: 'Administración' })).toBeVisible();

  for (const mode of ['dark', 'light'] as const) {
    await theme(page, mode);
    for (const width of [360, 1080]) {
      await page.setViewportSize({ width, height: 800 });
      await page.goto('/admin');
      await expect(page.getByRole('heading', { name: 'Administración', level: 1 })).toBeVisible();
      await expect(page.getByRole('heading', { name: 'Usuarios registrados' })).toBeVisible();
      await expect(page.getByText('Registros hoy')).toBeVisible();
      await expect(navigation.getByRole('link', { name: 'Administración' })).toHaveAttribute('aria-current', 'page');
      await expect(navigation.locator('.private-destinations a')).toHaveCount(5);
      expect(await page.evaluate(() => document.documentElement.scrollWidth), `${mode} ${width}`).toBeLessThanOrEqual(width);
      const row = page.locator('.admin-table tbody tr').first();
      await expect(row).toContainText(adminEmail!);
      // A table at 1080 px, stacked cards at 360 px.
      await expect(row).toHaveCSS('display', width >= 1080 ? 'table-row' : 'block');
      await page.screenshot({ path: `test-results/admin-${mode}-${width}.png`, fullPage: true });
    }
  }

  // A failed load is announced as an alert and the retry button recovers.
  let fail = true;
  await page.route('**/api/admin/metrics', route => (fail ? route.abort() : route.continue()));
  await page.goto('/admin');
  await expect(page.getByRole('alert')).toContainText('No se pudo cargar el panel');
  fail = false;
  await page.getByRole('button', { name: 'Reintentar panel' }).click();
  await expect(page.getByRole('heading', { name: 'Usuarios registrados' })).toBeVisible();
});

test('an ordinary user gets no admin link and a not-found page', async ({ page }) => {
  await register(page, 'Usuario común', `common-${randomUUID()}@example.test`);
  const navigation = page.getByRole('navigation', { name: 'Navegación privada' });
  await expect(navigation.getByRole('link', { name: 'Tablero' })).toBeVisible();
  await expect(navigation.getByRole('link', { name: 'Administración' })).toHaveCount(0);
  await page.goto('/admin');
  await expect(page.getByRole('heading', { name: 'No encontrado' })).toBeVisible();
  await expect(page.getByText('Usuarios registrados')).toHaveCount(0);
});
