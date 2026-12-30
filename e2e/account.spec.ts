import { expect, PASSWORD, test } from './fixtures';

test('a visitor registers, signs out and signs in to the page they wanted', async ({ page }) => {
  const email = `new-${Date.now()}@example.com`;
  await page.goto('/register');
  for (const [label, value] of Object.entries({ 'Full Name': 'Nina New', Email: email, 'Organization Name': 'New', Password: PASSWORD, 'Confirm Password': PASSWORD })) {
    await page.getByLabel(label, { exact: true }).fill(value);
  }
  await page.getByRole('button', { name: 'Create Account' }).click();
  await page.getByLabel('Profile menu').click();
  await page.getByRole('button', { name: 'Sign Out' }).click();
  await expect(page.getByRole('button', { name: 'Sign In' })).toBeVisible();

  await page.goto('/crm/customers');
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password', { exact: true }).fill('Wrong-Horse-1');
  await page.getByRole('button', { name: 'Sign In' }).click();
  await expect(page.getByRole('alert')).toBeVisible();
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign In' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Customers' })).toBeVisible();
  await page.reload();
  await expect(page.getByRole('heading', { level: 1, name: 'Customers' })).toBeVisible();
});

test('an invited viewer reads and changes nothing; the link works once', async ({ ui, browser }) => {
  await ui.page.goto('/admin/invitations');
  await ui.page.getByRole('button', { name: 'New invitation' }).first().click();
  await ui.fill({ 'Email *': `viewer-${Date.now()}@example.com`, 'Role *': 'Viewer' });
  await ui.dialog.getByRole('button', { name: 'Create' }).click();
  const link = await ui.page.getByLabel('Link').inputValue();

  const phone = await browser.newPage({ viewport: { width: 390, height: 844 } });
  await phone.goto(link);
  for (const [label, value] of Object.entries({ 'Full name': 'Vic Viewer', Password: PASSWORD, 'Confirm password': PASSWORD })) {
    await phone.getByLabel(label, { exact: true }).fill(value);
  }
  await phone.getByRole('button', { name: 'Create account' }).click();
  await expect(phone.getByLabel('Profile menu')).toBeVisible();
  await phone.goto('/crm/customers');
  await expect(phone.getByRole('heading', { level: 1, name: 'Customers' })).toBeVisible();
  await expect(phone.getByRole('button', { name: 'New customer' })).toHaveCount(0);
  expect(await phone.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(0);
  const status = await phone.evaluate(async () => (await fetch('/api/v1/customers', {
    method: 'POST', headers: { Authorization: `Bearer ${localStorage.getItem('nexora_auth_token')}`, Accept: 'application/json' },
  })).status);
  expect(status).toBe(403);

  const second = await browser.newPage();
  await second.goto(link);
  await expect(second.getByRole('alert')).toContainText('already used');
});

test('an organization does not see the records of another', async ({ api, playwright, baseURL }) => {
  const { data } = await (await api.post('/api/v1/customers', { data: { name: 'Secret', email: 'secret@example.com' } })).json();
  const stranger = await playwright.request.newContext({ baseURL, extraHTTPHeaders: { Accept: 'application/json' } });
  const { data: { token } } = await (await stranger.post('/api/v1/auth/register', {
    data: { name: 'S', email: `stranger-${Date.now()}@example.com`, password: PASSWORD, password_confirmation: PASSWORD, organization_name: 'Other' },
  })).json();
  const headers = { Authorization: `Bearer ${token}` };
  expect((await stranger.get(`/api/v1/customers/${data.id}`, { headers })).status()).toBe(404);
  expect((await (await stranger.get('/api/v1/customers', { headers })).json()).data.total).toBe(0);
  await stranger.dispose();
});
