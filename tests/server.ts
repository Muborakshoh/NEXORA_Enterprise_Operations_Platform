/** A stubbed HTTP server (`fetch`) for tests of the real app. */

import { vi } from 'vitest';
import { render } from '@testing-library/react';
import { createElement } from 'react';
import App from '../src/App';
import { router } from '../src/app/routes';
import { tokenManager } from '../src/core/api/client';

export interface Call { method: string; path: string; params: URLSearchParams; body: unknown; headers: Record<string, string> }
type Handler = (call: Call) => Response;

const json = (body: unknown, status = 200) =>
  new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
export const ok = (data: unknown) => json({ success: true, data });
export const fail = (status: number, message: string, errors?: Record<string, string[]>) => json({ success: false, message, errors }, status);

const MODULES = ['crm', 'finance', 'inventory', 'infrastructure', 'analytics', 'ai', 'security', 'members'];
export const OWNER = {
  id: 'u1', name: 'Jane Roe', email: 'jane@example.test', organization_id: 'o1', role: 'owner',
  permissions: [...MODULES.flatMap((m) => [`${m}.view`, `${m}.manage`]), 'ai.use', 'audit.view'],
};
export const VIEWER = { ...OWNER, role: 'viewer', permissions: ['crm', 'finance', 'inventory', 'infrastructure', 'analytics', 'ai', 'members'].map((m) => `${m}.view`) };

/** @param handlers by 'METHOD /path'; everything else answers 404 */
export function serve(handlers: Record<string, Handler>, user: object | null = OWNER) {
  const calls: Call[] = [];
  if (user) tokenManager.setSession('token', '2099-01-01T00:00:00Z');
  else tokenManager.clear();
  const all: Record<string, Handler> = {
    'GET /auth/user': () => ok(user),
    'GET /security/events': () => ok({ events: [], total: 0, summary: {} }),
    ...handlers,
  };
  vi.stubGlobal('fetch', vi.fn(async (input: string, init: RequestInit) => {
    const url = new URL(input);
    const call: Call = {
      method: init.method ?? 'GET',
      path: url.pathname.replace('/api/v1', ''),
      params: url.searchParams,
      body: typeof init.body === 'string' ? JSON.parse(init.body) : undefined,
      headers: Object.fromEntries(new Headers(init.headers)),
    };
    calls.push(call);
    return all[`${call.method} ${call.path}`]?.(call) ?? fail(404, 'Not found.');
  }));
  return { handlers: all, of: (method: string, path: string) => calls.filter((c) => c.method === method && c.path === path) };
}

export async function open(path: string) {
  await router.navigate(path);
  render(createElement(App));
}
