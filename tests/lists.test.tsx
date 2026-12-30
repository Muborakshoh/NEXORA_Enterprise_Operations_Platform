/** List pages of the real app against a stubbed HTTP server (`fetch`). */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import App from '../src/App';
import { router } from '../src/app/routes';
import { tokenManager } from '../src/core/api/client';

const json = (body: unknown, status = 200) =>
  new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
const ok = (data: unknown) => json({ success: true, data });
const fail = (status: number, message: string) => json({ success: false, message }, status);

const user = {
  id: 'u1', name: 'Jane Roe', email: 'jane@example.test', organization_id: 'o1', role: 'owner',
  permissions: ['ai.view', 'ai.use', 'ai.manage', 'analytics.view', 'analytics.manage', 'security.view', 'security.manage', 'audit.view'],
};
const tool = (id: string) => ({
  id, name: `Tool ${id}`, description: 'd', category: 'custom', parameters: null, return_type: 'object', enabled: true,
  created_at: '2026-01-01T00:00:00Z', updated_at: '2026-01-01T00:00:00Z',
});

type Handler = (url: URL, init: RequestInit) => Response | Promise<Response>;
let handlers: Record<string, Handler>;

beforeEach(() => {
  tokenManager.setSession('token', '2099-01-01T00:00:00Z');
  handlers = {
    'GET /auth/user': () => ok(user),
    'GET /security/events': () => ok({ events: [], total: 0, summary: {} }),
  };
  vi.stubGlobal('fetch', vi.fn(async (input: string, init: RequestInit) => {
    const url = new URL(input);
    return handlers[`${init.method} ${url.pathname.replace('/api/v1', '')}`]?.(url, init) ?? fail(404, 'Not found.');
  }));
});

async function open(path: string) {
  await router.navigate(path);
  render(<App />);
}

describe('a list page', () => {
  const pages: [string, string, string, RegExp][] = [
    ['/ai/tools', '/ai/tools', 'tools', /no tools found/i],
    ['/ai/analytics', '/ai/analytics', 'analytics', /no analytics found/i],
    ['/ai/assistants', '/ai/assistants', 'assistants', /no assistants found/i],
    ['/ai/anomaly-detection', '/ai/anomaly/detectors', 'detectors', /no detectors found/i],
    ['/ai/recommendations', '/ai/recommendations', 'recommendations', /no recommendations available/i],
    ['/analytics/dashboards', '/analytics/dashboards', 'dashboards', /no dashboards found/i],
    ['/analytics/reports', '/analytics/reports', 'reports', /no reports found/i],
    ['/analytics/exports', '/analytics/exports', 'exports', /no exports found/i],
    ['/analytics/aggregations', '/analytics/aggregations', 'aggregations', /no aggregations found/i],
    ['/security/audit', '/security/audit', 'logs', /no audit logs found/i],
    ['/security/events', '/security/events', 'events', /no security events found/i],
    ['/security/sessions', '/security/sessions', 'sessions', /no sessions found/i],
    ['/security/suspicious', '/security/suspicious', 'activities', /no suspicious activities/i],
  ];

  it.each(pages)('%s shows a load error instead of an empty list, and can retry', async (page, endpoint, key, empty) => {
    handlers[`GET ${endpoint}`] = () => fail(503, 'The service is paused.');
    await open(page);

    const alert = await screen.findByRole('alert');
    expect(alert).toHaveTextContent('The service is paused.');
    expect(screen.queryByText(empty)).not.toBeInTheDocument();

    handlers[`GET ${endpoint}`] = () => ok({ [key]: [], total: 0, summary: {} });
    await userEvent.click(within(alert).getByRole('button', { name: 'Try again' }));

    expect(await screen.findByText(empty)).toBeInTheDocument();
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });

  it('loads the next page and searches on the server', async () => {
    const all = Array.from({ length: 60 }, (_, i) => tool(`#${i}`));
    const searches: string[] = [];
    handlers['GET /ai/tools'] = (url) => {
      const search = url.searchParams.get('search') ?? '';
      searches.push(search);
      const found = all.filter((t) => t.name.includes(search));
      const offset = Number(url.searchParams.get('offset'));
      return ok({ tools: found.slice(offset, offset + Number(url.searchParams.get('limit'))), total: found.length });
    };
    await open('/ai/tools');

    expect(await screen.findByText('Showing 50 of 60')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Load More' }));
    expect(await screen.findByText('Tool #59')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Load More' })).not.toBeInTheDocument();

    await userEvent.type(screen.getByPlaceholderText('Search tools...'), '#59');
    await waitFor(() => expect(screen.queryByText('Tool #0')).not.toBeInTheDocument());
    expect(await screen.findByText('Tool #59')).toBeInTheDocument();
    expect(searches.at(-1)).toBe('#59');
  });

  it('ignores a late answer to an earlier search', async () => {
    let answerSlow!: (response: Response) => void;
    handlers['GET /ai/tools'] = (url) =>
      url.searchParams.get('search') === 'slow'
        ? new Promise((resolve) => { answerSlow = resolve; })
        : ok({ tools: [tool('fresh')], total: 1 });
    await open('/ai/tools');
    const search = await screen.findByPlaceholderText('Search tools...');

    await userEvent.type(search, 'slow');
    await waitFor(() => expect(answerSlow).toBeDefined());
    await userEvent.clear(search);
    expect(await screen.findByText('Tool fresh')).toBeInTheDocument();

    answerSlow(ok({ tools: [tool('stale')], total: 1 }));
    await new Promise((resolve) => setTimeout(resolve, 20));
    expect(screen.queryByText('Tool stale')).not.toBeInTheDocument();
  });

  it('shows why creating failed and keeps the form open', async () => {
    handlers['GET /ai/tools'] = () => ok({ tools: [], total: 0 });
    handlers['POST /ai/tools'] = () => json({ success: false, message: 'x', errors: { name: ['The name field is required.'] } }, 422);
    await open('/ai/tools');

    await userEvent.click(await screen.findByRole('button', { name: 'Create Tool' }));
    await userEvent.click(screen.getAllByRole('button', { name: 'Create Tool' }).at(-1)!);

    expect(await screen.findByText('The name field is required.')).toBeInTheDocument();
    expect(screen.getByPlaceholderText('query_database')).toBeInTheDocument();
  });

  it('updates the summary after an action and shows why one failed', async () => {
    let status = 'active';
    const event = () => ({ id: 'e1', type: 'custom', severity: 'high', title: 'Strange login', description: 'd', source: 'api', ip_address: '192.0.2.1', status, created_at: '2026-01-01T00:00:00Z', metadata: null });
    handlers['GET /security/events'] = () =>
      ok({ events: [event()], total: 1, summary: { total: 1, active: status === 'active' ? 7 : 6 } });
    handlers['POST /security/events/e1/acknowledge'] = () => fail(403, 'You may not do this.');
    await open('/security/events');

    await userEvent.click(await screen.findByRole('button', { name: /acknowledge/i }));
    expect(await screen.findByRole('alert')).toHaveTextContent('You may not do this.');
    expect(screen.getByText('7')).toBeInTheDocument();

    handlers['POST /security/events/e1/acknowledge'] = () => { status = 'acknowledged'; return ok(event()); };
    await userEvent.click(screen.getByRole('button', { name: /acknowledge/i }));
    expect(await screen.findByText('6')).toBeInTheDocument();
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });
});

describe('the assistant chat', () => {
  it('says that AI is not available while no assistant is set up', async () => {
    handlers['GET /ai/assistants'] = () => ok({ assistants: [], total: 0 });
    await open('/ai/assistant');
    expect(await screen.findByText(/AI is not available yet/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /set one up/i })).toHaveAttribute('href', '/ai/assistants');
  });

  it('opens the assistant from the link and shows why a message failed', async () => {
    handlers['GET /ai/assistants'] = () => ok({ assistants: [{ id: 'a1', name: 'Helper', model: 'm', is_active: true }], total: 1 });
    handlers['POST /ai/assistants/a1/chat'] = () => fail(500, 'Server Error');
    await open('/ai/assistant?assistant=a1');

    await userEvent.type(await screen.findByPlaceholderText('Type your message...'), 'Hello{Enter}');
    expect(await screen.findByRole('alert')).toHaveTextContent('Server Error');
    expect(screen.getByText('Hello')).toBeInTheDocument();
  });
});
