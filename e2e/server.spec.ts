/** What nginx and PHP answer, without a browser. */

import { expect, test } from '@playwright/test';

test('every answer carries the security headers', async ({ request }) => {
  for (const path of ['/', '/crm/customers', '/api/v1/auth/user', '/assets/missing.js']) {
    const headers = (await request.get(path)).headers();
    expect(headers['content-security-policy'], path).toContain("default-src 'none'");
    expect(headers['content-security-policy'], path).not.toContain('unsafe');
    expect(headers['x-content-type-options'], path).toBe('nosniff');
    expect(headers['x-frame-options'], path).toBe('DENY');
    expect(headers['strict-transport-security'], path).toBeTruthy();
    expect(headers['x-powered-by'], path).toBeUndefined();
    expect(headers.server, path).toBe('nginx');
  }
});

test('assets are cached, the page and the API are not', async ({ request }) => {
  const page = await request.get('/');
  expect(page.headers()['cache-control']).toBe('no-cache');
  const asset = (await page.text()).match(/\/assets\/[^"]+\.js/)![0];
  expect((await request.get(asset)).headers()['cache-control']).toBe('max-age=31536000');
  expect((await request.get('/assets/missing.js')).status()).toBe(404);
  expect((await request.get('/api/v1/auth/user')).headers()['cache-control']).toContain('no-store');
});

test('errors are JSON without internals, and files of the server stay hidden', async ({ request }) => {
  const missing = await request.get('/api/v1/nothing');
  expect(missing.status()).toBe(404);
  expect(Object.keys(await missing.json())).toEqual(['success', 'message']);
  for (const path of ['/.env', '/index.php', '/composer.json', '/storage/logs/laravel.log', '/.git/config']) {
    const text = await (await request.get(path)).text();
    expect(text, path).toContain('<div id="root">');
  }
});

test('a body over 1 MB is refused and the health check answers', async ({ request }) => {
  expect((await request.post('/api/v1/auth/login', { data: Buffer.alloc(1_100_000) })).status()).toBe(413);
  expect((await request.get('/up')).status()).toBe(200);
});

test('a foreign page may not read the API', async ({ request }) => {
  const { 'access-control-allow-origin': origin } = (await request.get('/api/v1/auth/user', { headers: { Origin: 'https://evil.example' } })).headers();
  expect(origin).not.toBe('*');
  expect(origin).not.toBe('https://evil.example');
});
