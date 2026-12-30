/** One new organization with a signed-in owner per worker, created through the real API. */

import { expect, request, test as base, type APIRequestContext, type Page } from '@playwright/test';

export const PASSWORD = 'Correct-Horse-1';

interface Owner { email: string; token: string; expiresAt: string }
interface Fixtures { ui: Ui; signedIn: Page }
interface WorkerFixtures { owner: Owner; api: APIRequestContext }

export const test = base.extend<Fixtures, WorkerFixtures>({
  owner: [async ({ playwright }, use, { project, workerIndex }) => {
    void playwright;
    const context = await request.newContext({ baseURL: project.use.baseURL });
    const email = `owner-${Date.now()}-${workerIndex}@example.com`;
    const response = await context.post('/api/v1/auth/register', {
      data: { name: 'Olga Owner', email, password: PASSWORD, password_confirmation: PASSWORD, organization_name: 'Acme' },
    });
    expect(response.status(), await response.text()).toBe(201);
    const { token, expires_at } = (await response.json()).data;
    await context.dispose();
    await use({ email, token, expiresAt: expires_at });
  }, { scope: 'worker' }],

  api: [async ({ owner }, use, { project }) => {
    const context = await request.newContext({
      baseURL: project.use.baseURL,
      extraHTTPHeaders: { Authorization: `Bearer ${owner.token}`, Accept: 'application/json' },
    });
    await use(context);
    await context.dispose();
  }, { scope: 'worker' }],

  /** The page of the owner. A script error or a violated Content-Security-Policy fails the test. */
  signedIn: async ({ page, owner }, use) => {
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => {
      if (message.type() === 'error' && !message.text().startsWith('Failed to load resource')) errors.push(message.text());
    });
    page.on('dialog', (dialog) => void dialog.accept());
    await page.addInitScript(([token, expiresAt]) => {
      localStorage.setItem('nexora_auth_token', token);
      localStorage.setItem('nexora_auth_expires_at', expiresAt);
    }, [owner.token, owner.expiresAt]);
    await use(page);
    expect(errors).toEqual([]);
  },

  ui: async ({ signedIn }, use) => { await use(new Ui(signedIn)); },
});

export { expect };

/** Fills the forms the way a person does: by label. */
export class Ui {
  constructor(readonly page: Page) {}

  get dialog() { return this.page.getByRole('dialog'); }

  async fill(values: Record<string, string>) {
    for (const [label, value] of Object.entries(values)) {
      const control = this.dialog.getByLabel(label, { exact: true });
      if ((await control.evaluate((element) => element.tagName)) !== 'SELECT') {
        await control.fill(value);
        continue;
      }
      const option = control.locator('option', { hasText: value }).first();
      await option.waitFor({ state: 'attached' });
      await control.selectOption((await option.getAttribute('value'))!);
    }
  }

  async submit(name: string) {
    await this.dialog.getByRole('button', { name, exact: true }).click();
    await expect(this.dialog).toHaveCount(0);
  }

  async create(path: string, button: string, values: Record<string, string>, submit = 'Create') {
    await this.page.goto(path);
    await this.page.getByRole('button', { name: button, exact: true }).first().click();
    await this.fill(values);
    await this.submit(submit);
  }
}

/** Creates a record through the API and returns it. */
export async function make(api: APIRequestContext, path: string, data: object) {
  const response = await api.post(`/api/v1${path}`, { data });
  expect(response.status(), await response.text()).toBe(201);
  return (await response.json()).data;
}
