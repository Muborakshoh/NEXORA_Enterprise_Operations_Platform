/** The files are made by the worker, which gets its jobs through RabbitMQ. */

import { readFileSync } from 'node:fs';
import type { Locator, Page } from '@playwright/test';
import { expect, make, test } from './fixtures';

const source = { 'Data source *': 'Transactions' };

test.beforeAll(async ({ api }) => {
  const account = await make(api, '/accounts', { name: 'Analytics', type: 'bank', currency: 'EUR' });
  for (const amount of [49.99, 10]) {
    await make(api, '/transactions', { account_id: account.id, type: 'income', amount, description: 'Sale', date: new Date().toISOString().slice(0, 10) });
  }
});

async function download(page: Page, button: Locator) {
  await button.waitFor({ timeout: 30_000 });
  const [file] = await Promise.all([page.waitForEvent('download'), button.click()]);
  return { name: file.suggestedFilename(), content: readFileSync(await file.path()) };
}

test('an export arrives as an Excel file', async ({ ui }) => {
  await ui.create('/analytics/exports', 'Create Export', { 'Name *': 'All money', ...source, 'Format *': 'Excel' }, 'Create Export');
  const { name, content } = await download(ui.page, ui.page.getByRole('button', { name: 'Download' }));
  expect(name).toBe('All money.xlsx');
  expect(content.subarray(0, 2).toString()).toBe('PK');
});

test('a report arrives as a PDF', async ({ ui }) => {
  await ui.create('/analytics/reports', 'Create Report', { 'Name *': 'Monthly', ...source }, 'Create Report');
  await ui.page.getByTitle('Run and download').click();
  await ui.dialog.getByRole('button', { name: 'Run as PDF' }).click();
  const { name, content } = await download(ui.page, ui.dialog.getByRole('button', { name: 'Download' }));
  expect(name).toBe('Monthly.pdf');
  expect(content.subarray(0, 5).toString()).toBe('%PDF-');
});

test('a dashboard shows the sum of the records', async ({ ui }) => {
  const { page } = ui;
  await page.goto('/analytics/dashboards');
  await page.getByRole('button', { name: 'Create Dashboard' }).click();
  await ui.fill({ 'Name *': 'Money' });
  await ui.submit('Create Dashboard');
  await page.getByRole('button', { name: 'Add widget' }).click();
  await ui.fill({ 'Title *': 'Total', ...source, 'Calculate *': 'Sum', 'Measure *': 'Amount' });
  await ui.submit('Add widget');
  await expect(page.getByText(/59\.99/).first()).toBeVisible();
});

test('without a provider key AI says so instead of inventing an answer', async ({ ui }) => {
  const { page } = ui;
  await page.goto('/ai/assistant');
  await expect(page.getByText('AI is not available yet')).toBeVisible();
  await ui.create('/ai/analytics', 'Create Analytics', { 'Name *': 'Trend', ...source }, 'Create Analytics');
  await page.getByRole('button', { name: 'Run', exact: true }).click();
  await expect(page.getByRole('alert')).toContainText('AI is not available');
});
