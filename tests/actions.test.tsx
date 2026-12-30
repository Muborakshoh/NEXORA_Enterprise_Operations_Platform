/** Every action button of the pages against a stubbed HTTP server: what is sent, and what is shown afterwards. */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { fail, ok, open, serve, VIEWER } from './server';

const at = '2026-01-01T00:00:00Z';
const securityEvent = { id: 'x1', type: 'custom', severity: 'high', title: 'Row', description: 'd', source: 'api', ip_address: '192.0.2.1', status: 'active', acknowledged: false, metadata: null, created_at: at };
const activity = { id: 'x1', type: 'brute_force', confidence: 90, title: 'Row', description: 'd', ip_address: '192.0.2.1', indicators: [{ type: 'a', value: '5', description: 'Five failures', severity: 'high' }], status: 'detected', reviewed: false, created_at: at };
const session = { id: 'x1', device_type: 'desktop', browser: 'Row', os: 'Linux', ip_address: '192.0.2.1', is_current: false, is_active: true, last_active_at: at, created_at: at, expires_at: at };
const detector = { id: 'x1', name: 'Row', algorithm: 'statistical', data_source: 'transactions', metric: 'amount', config: {}, enabled: true, created_at: at };
const recommendation = { id: 'x1', type: 'optimization', category: 'finance', title: 'Row', description: 'd', impact: 'high', confidence: 0.8, status: 'new', created_at: at };
const assistant = { id: 'x1', name: 'Row', model: 'm', provider: 'groq', is_active: true, has_api_key: true, capabilities: [], created_at: at };
const tool = { id: 'x1', name: 'Row', description: 'd', category: 'custom', parameters: null, return_type: 'object', enabled: true, created_at: at };
const analysis = { id: 'x1', name: 'Row', type: 'trend', data_source: 'transactions', query: {}, schedule: { frequency: 'daily', enabled: true }, last_run_at: at, created_at: at };
const dashboard = { id: 'x1', name: 'Row', description: null, widgets: [], is_default: false, is_public: false, created_at: at, updated_at: at };
const report = { id: 'x1', name: 'Row', type: 'custom', format: ['pdf'], data_source: 'transactions', query: {}, schedule: { frequency: 'daily', enabled: true }, status: 'draft', created_at: at, updated_at: at };
const aggregation = { id: 'x1', name: 'Row', data_source: 'transactions', metric: 'amount', aggregation_type: 'sum', dimensions: [], filters: null, created_at: at, updated_at: at };
const exported = { id: 'x1', name: 'Row', type: 'data', format: 'csv', data_source: 'transactions', status: 'failed', error: 'Too large.', created_at: at };
const lead = { id: 'x1', title: 'Row', contact_name: 'Bob', contact_email: 'b@example.test', status: 'new', priority: 'low', source: 'website', created_at: at };
const alert = { id: 'x1', title: 'Row', message: 'm', severity: 'critical', status: 'active', resource_type: 'server', resource_name: 'web', created_at: at };
const transaction = { id: 'x1', type: 'income', amount: '10.00', currency: 'EUR', description: 'Row', date: '2026-01-01', status: 'completed', account: { id: 'a', name: 'Bank' }, created_at: at };
const payment = { id: 'x1', amount: '10.00', currency: 'EUR', method: 'cash', status: 'completed', reference: 'Row', paid_at: at, invoice: { id: 'i', invoice_number: 'INV-1' }, created_at: at };
const invitation = { id: 'x1', email: 'row@example.test', role: 'member', expires_at: '2099-01-01T00:00:00Z', created_at: at };

const LISTS = {
  '/security/events': ['/security/events', 'events', securityEvent],
  '/security/suspicious': ['/security/suspicious', 'activities', activity],
  '/security/sessions': ['/security/sessions', 'sessions', session],
  '/ai/anomaly-detection': ['/ai/anomaly/detectors', 'detectors', detector],
  '/ai/recommendations': ['/ai/recommendations', 'recommendations', recommendation],
  '/ai/assistants': ['/ai/assistants', 'assistants', assistant],
  '/ai/tools': ['/ai/tools', 'tools', tool],
  '/ai/analytics': ['/ai/analytics', 'analytics', analysis],
  '/analytics/dashboards': ['/analytics/dashboards', 'dashboards', dashboard],
  '/analytics/reports': ['/analytics/reports', 'reports', report],
  '/analytics/aggregations': ['/analytics/aggregations', 'aggregations', aggregation],
  '/analytics/exports': ['/analytics/exports', 'exports', exported],
  '/crm/leads': ['/leads', 'leads', lead],
  '/infrastructure/alerts': ['/infrastructure-alerts', 'alerts', alert],
  '/finance/transactions': ['/transactions', 'transactions', transaction],
  '/finance/payments': ['/payments', 'payments', payment],
  '/admin/invitations': ['/organization/invitations', 'invitations', invitation],
} as const;
type Page = keyof typeof LISTS;

/** Shows one record on the page; `change` replaces its attributes later. */
async function page(path: Page, attributes: object = {}, user?: object) {
  const [endpoint, key, record] = LISTS[path];
  let row: object | null = { ...record, ...attributes };
  const server = serve({
    [`GET ${endpoint}`]: () => ok({ [key]: row ? [row] : [], total: row ? 1 : 0, summary: path === '/finance/transactions' ? [] : {} }),
    'GET /ai/anomaly/anomalies': () => ok({ anomalies: [], total: 0, summary: {} }),
  }, user);
  await open(path);
  await screen.findAllByText(/row/i);
  return { ...server, change: (next: object | null) => { row = next && { ...record, ...next }; } };
}

let confirmed: ReturnType<typeof vi.fn>;
beforeEach(() => {
  confirmed = vi.fn(() => true);
  vi.stubGlobal('confirm', confirmed);
});
afterEach(() => void vi.useRealTimers());

const ACTIONS: [Page, string, string, unknown?, object?][] = [
  ['/security/events', 'Acknowledge', 'POST /security/events/x1/acknowledge'],
  ['/security/events', 'Resolve', 'POST /security/events/x1/resolve'],
  ['/security/events', 'Resolve', 'POST /security/events/x1/resolve', undefined, { status: 'acknowledged', acknowledged: true }],
  ['/security/events', 'False Positive', 'POST /security/events/x1/false-positive'],
  ['/security/suspicious', 'Investigate', 'POST /security/suspicious/x1/investigate'],
  ['/security/suspicious', 'Confirm Threat', 'POST /security/suspicious/x1/confirm'],
  ['/security/suspicious', 'False Positive', 'POST /security/suspicious/x1/false-positive'],
  ['/security/suspicious', 'Resolve', 'POST /security/suspicious/x1/resolve'],
  ['/security/sessions', 'Revoke Session', 'POST /security/sessions/x1/revoke'],
  ['/ai/anomaly-detection', 'Disable', 'POST /ai/anomaly/detectors/x1/toggle', { enabled: false }],
  ['/ai/anomaly-detection', 'Delete', 'DELETE /ai/anomaly/detectors/x1'],
  ['/ai/recommendations', 'Accept', 'POST /ai/recommendations/x1/accept'],
  ['/ai/recommendations', 'Mark as Implemented', 'POST /ai/recommendations/x1/implement', undefined, { status: 'accepted' }],
  ['/ai/recommendations', 'Refresh', 'POST /ai/recommendations/refresh'],
  ['/ai/assistants', 'Switch off', 'PUT /ai/assistants/x1', { is_active: false }],
  ['/ai/assistants', 'Delete', 'DELETE /ai/assistants/x1'],
  ['/ai/tools', 'Delete', 'DELETE /ai/tools/x1'],
  ['/ai/analytics', 'Pause schedule', 'PUT /ai/analytics/x1', { schedule: { frequency: 'daily', enabled: false } }],
  ['/ai/analytics', 'Delete', 'DELETE /ai/analytics/x1'],
  ['/analytics/dashboards', 'Set as default', 'POST /analytics/dashboards/x1/set-default'],
  ['/analytics/dashboards', 'Delete', 'DELETE /analytics/dashboards/x1'],
  ['/analytics/reports', 'Disable schedule', 'POST /analytics/reports/x1/toggle-schedule', { enabled: false }],
  ['/analytics/reports', 'Delete', 'DELETE /analytics/reports/x1'],
  ['/analytics/aggregations', 'Delete', 'DELETE /analytics/aggregations/x1'],
  ['/analytics/exports', 'Delete', 'DELETE /analytics/exports/x1'],
  ['/crm/leads', 'Convert', 'POST /leads/x1/convert'],
  ['/crm/leads', 'Delete', 'DELETE /leads/x1'],
  ['/infrastructure/alerts', 'Acknowledge', 'POST /infrastructure-alerts/x1/acknowledge'],
  ['/infrastructure/alerts', 'Resolve', 'POST /infrastructure-alerts/x1/resolve'],
  ['/finance/transactions', 'Reverse', 'DELETE /transactions/x1'],
  ['/finance/payments', 'Refund', 'POST /payments/x1/refund'],
  ['/admin/invitations', 'Revoke', 'DELETE /organization/invitations/x1'],
];

describe('an action', () => {
  it.each(ACTIONS)('%s: %s sends %s', async (path, button, request, body, attributes) => {
    const { handlers, of } = await page(path, attributes);
    const [method, url] = request.split(' ');

    // The reason of a failure is shown and the record stays.
    handlers[request] = () => fail(409, 'Not possible now.');
    await userEvent.click(screen.getByRole('button', { name: button }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Not possible now.');
    expect(screen.getAllByText(/row/i).length).toBeGreaterThan(0);

    handlers[request] = () => ok({ ...LISTS[path][2], ...attributes, recommendations: [], total: 0, summary: {} });
    await userEvent.click(screen.getByRole('button', { name: button }));
    await waitFor(() => expect(of(method, url)).toHaveLength(2));
    if (body) expect(of(method, url)[1].body).toEqual(body);
    await waitFor(() => expect(screen.queryByRole('alert')).not.toBeInTheDocument());
  });

  const asked = ACTIONS.filter(([, button]) => ['Delete', 'Revoke', 'Revoke Session', 'Confirm Threat', 'Convert', 'Reverse', 'Refund'].includes(button));
  it.each(asked)('%s: %s asks first and does nothing on "no"', async (path, button, request) => {
    confirmed.mockReturnValue(false);
    const { of } = await page(path);
    await userEvent.click(screen.getByRole('button', { name: button }));
    expect(confirmed).toHaveBeenCalledOnce();
    const [method, url] = request.split(' ');
    expect(of(method, url)).toHaveLength(0);
  });

  it.each(['/ai/anomaly-detection', '/ai/recommendations', '/ai/assistants', '/ai/tools', '/analytics/dashboards', '/analytics/reports', '/analytics/exports', '/crm/leads', '/infrastructure/alerts', '/finance/transactions', '/finance/payments'] as Page[])(
    '%s offers a viewer nothing that changes data', async (path) => {
      await page(path, {}, VIEWER);
      const names = ACTIONS.filter(([of]) => of === path).map(([, button]) => button);
      for (const name of [...names, 'Edit']) expect(screen.queryByRole('button', { name })).not.toBeInTheDocument();
    },
  );
});

describe('security', () => {
  it('offers nothing for what is closed', async () => {
    await page('/security/events', { status: 'resolved', acknowledged: true });
    expect(screen.queryByRole('button', { name: /resolve|acknowledge|false positive/i })).not.toBeInTheDocument();
  });

  it.each([{ is_current: true }, { is_active: false }])('does not offer to revoke the session %o', async (attributes) => {
    await page('/security/sessions', attributes);
    expect(screen.queryByRole('button', { name: 'Revoke Session' })).not.toBeInTheDocument();
  });

  it('revokes all other sessions', async () => {
    const { handlers, of } = serve({
      'GET /security/sessions': () => ok({ sessions: [{ ...session, is_current: true }, { ...session, id: 'x2' }], total: 2, summary: { total: 2, active: 2, current: 1 } }),
    });
    handlers['POST /security/sessions/revoke-others'] = () => ok(null);
    await open('/security/sessions');
    await userEvent.click(await screen.findByRole('button', { name: 'Revoke All Others' }));
    await waitFor(() => expect(of('POST', '/security/sessions/revoke-others')).toHaveLength(1));
  });

  it.each([
    ['/security/events', 'Search events...', ['high', 'acknowledged'], { severity: 'high', status: 'acknowledged' }],
    ['/security/suspicious', 'Search activities...', ['brute_force', 'confirmed'], { type: 'brute_force', status: 'confirmed' }],
  ] as const)('%s filters on the server', async (path, placeholder, choices, expected) => {
    const { of } = await page(path);
    const selects = screen.getAllByRole('combobox');
    for (const [index, choice] of choices.entries()) await userEvent.selectOptions(selects[index], choice);
    await userEvent.type(screen.getByPlaceholderText(placeholder), 'abc');
    await waitFor(() => {
      const { params } = of('GET', path).at(-1)!;
      expect(params.get('search')).toBe('abc');
      for (const [name, value] of Object.entries(expected)) expect(params.getAll(name).concat(params.getAll(`${name}[]`))).toEqual([value]);
    });
  });

  it('exports what the filter shows', async () => {
    const log = { id: 'l1', action: 'update', resource_type: 'customer', resource_name: 'Ada', user: { name: 'Jane', email: 'jane@example.test' }, ip_address: '192.0.2.1', created_at: at };
    const { of, handlers } = serve({ 'GET /security/audit': () => ok({ logs: [log], total: 1 }) });
    const saved = vi.fn(() => 'blob:x');
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: saved, revokeObjectURL: vi.fn() }));
    const clicked = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined);
    await open('/security/audit');
    await screen.findByText(/Ada/);
    await userEvent.selectOptions(screen.getByRole('combobox'), 'update');

    handlers['GET /security/audit/export'] = () => fail(429, 'Too many requests.');
    await userEvent.click(screen.getByRole('button', { name: 'Export CSV' }));
    expect(await screen.findByRole('alert')).toBeInTheDocument();
    expect(saved).not.toHaveBeenCalled();

    handlers['GET /security/audit/export'] = () => new Response('[]', { headers: { 'Content-Type': 'application/json' } });
    await userEvent.click(screen.getByRole('button', { name: 'Export JSON' }));
    await waitFor(() => expect(clicked).toHaveBeenCalledOnce());
    const { params } = of('GET', '/security/audit/export').at(-1)!;
    expect(params.get('format')).toBe('json');
    expect(params.toString()).toContain('update');
    clicked.mockRestore();
  });
});

describe('AI', () => {
  it('works off anomalies', async () => {
    const anomaly = { id: 'n1', detector: { name: 'Money' }, timestamp: at, value: 5, expected_value: 1, deviation: 4, severity: 'high', status: 'detected', created_at: at };
    const { of } = serve({
      'GET /ai/anomaly/detectors': () => ok({ detectors: [], total: 0 }),
      'GET /ai/anomaly/anomalies': () => ok({ anomalies: [anomaly], total: 1, summary: { detected: 1 } }),
      'POST /ai/anomaly/anomalies/n1/status': () => ok(anomaly),
      'POST /ai/anomaly/anomalies/n1/resolve': () => ok(anomaly),
    });
    await open('/ai/anomaly-detection');
    await userEvent.click(await screen.findByRole('button', { name: /^Anomalies/ }));
    for (const name of ['Investigate', 'False Positive', 'Resolve']) await userEvent.click(await screen.findByRole('button', { name }));
    await waitFor(() => expect(of('POST', '/ai/anomaly/anomalies/n1/resolve')).toHaveLength(1));
    expect(of('POST', '/ai/anomaly/anomalies/n1/status').map(({ body }) => body)).toEqual([{ status: 'investigating' }, { status: 'false_positive' }]);

    await userEvent.selectOptions(screen.getByLabelText('Severity'), 'critical');
    await waitFor(() => expect(of('GET', '/ai/anomaly/anomalies').at(-1)!.params.toString()).toContain('critical'));
  });

  it('asks for the reason of a rejection and can be cancelled', async () => {
    const { handlers, of } = await page('/ai/recommendations');
    handlers['POST /ai/recommendations/x1/reject'] = () => ok(recommendation);
    const prompt = vi.fn<() => string | null>(() => null);
    vi.stubGlobal('prompt', prompt);
    await userEvent.click(screen.getByRole('button', { name: 'Reject' }));
    expect(of('POST', '/ai/recommendations/x1/reject')).toHaveLength(0);
    prompt.mockReturnValue('Too expensive');
    await userEvent.click(screen.getByRole('button', { name: 'Reject' }));
    await waitFor(() => expect(of('POST', '/ai/recommendations/x1/reject')[0]?.body).toEqual({ reason: 'Too expensive' }));
  });

  it('shows the results of an analysis, also the failed ones', async () => {
    const { handlers } = await page('/ai/analytics');
    handlers['GET /ai/analytics/x1/results'] = () => ok({ total: 2, results: [
      { id: 'r1', started_at: at, error: null, result: { summary: { model: 'm-1', total_records: 12, text: 'Sales grow.' }, insights: [{ title: 'Peak', description: 'In May.' }], recommendations: ['Hire.'] } },
      { id: 'r2', started_at: at, error: 'The provider did not answer.', result: null },
    ] });
    await userEvent.click(screen.getByRole('button', { name: 'Results' }));
    const dialog = await screen.findByRole('dialog', { name: 'Row' });
    for (const text of ['Sales grow.', 'Peak', 'In May.', 'Hire.', 'The provider did not answer.', /written by m-1 from 12 records/]) {
      expect(await within(dialog).findByText(text)).toBeInTheDocument();
    }
  });
});

describe('analytics', () => {
  it('removes a widget and keeps the others', async () => {
    const widget = (id: string, title: string) => ({ id, type: 'kpi_card', title, config: {}, position: { x: 0, y: 0, w: 4, h: 2 } });
    const { of } = serve({
      'GET /analytics/dashboards/x1': () => ok({ ...dashboard, widgets: [widget('w1', 'Income'), widget('w2', 'Costs')] }),
      'GET /analytics/dashboards/x1/data': () => ok({ widgets: [] }),
      'PUT /analytics/dashboards/x1': () => ok(dashboard),
    });
    await open('/analytics/dashboards/x1');
    await userEvent.click(await screen.findByRole('button', { name: 'Remove Income' }));
    await waitFor(() => expect(of('PUT', '/analytics/dashboards/x1')[0]?.body).toEqual({ widgets: [widget('w2', 'Costs')] }));
  });

  it('follows an export until it is finished', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const { change, of } = await page('/analytics/exports', { status: 'processing', error: null });
    expect(screen.queryByRole('button', { name: 'Download' })).not.toBeInTheDocument();
    change({ status: 'completed', error: null, file_size: 10 });
    await act(() => vi.advanceTimersByTimeAsync(3000));
    expect(await screen.findByRole('button', { name: 'Download' })).toBeInTheDocument();

    const requests = of('GET', '/analytics/exports').length;
    await act(() => vi.advanceTimersByTimeAsync(9000));
    expect(of('GET', '/analytics/exports')).toHaveLength(requests);
  });
});

describe('a page that crashes', () => {
  it('keeps the menu and shows no internals', async () => {
    const silenced = vi.spyOn(console, 'error').mockImplementation(() => undefined);
    serve({ 'GET /security/suspicious': () => ok({ activities: [{ ...activity, indicators: null }], total: 1, summary: {} }) });
    await open('/security/suspicious');
    expect(await screen.findByRole('heading', { name: 'Something went wrong' })).toBeInTheDocument();
    expect(document.body.textContent).not.toMatch(/TypeError|Cannot read|at \w+ \(/);
    await userEvent.click(screen.getAllByRole('link', { name: /sessions/i })[0]);
    expect(await screen.findByRole('heading', { name: 'Active Sessions' })).toBeInTheDocument();
    silenced.mockRestore();
  });
});
