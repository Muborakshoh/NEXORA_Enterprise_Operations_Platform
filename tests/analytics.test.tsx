/** Analytics and AI pages of the real app against a stubbed HTTP server. */

import { describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ResultView } from '../src/shared/components/analytics/ResultView';
import { fail, ok, open, serve, VIEWER } from './server';

const field = (name: string, role: string, extra = {}) => ({ name, role, type: 'string', nullable: false, is_reference: false, ...extra });
const sources = () => ok({
  data_sources: [
    { id: 'transactions', name: 'Transactions', schema: { fields: [field('amount', 'measure'), field('type', 'dimension'), field('account_id', 'dimension', { is_reference: true }), field('date', 'time')] } },
    { id: 'customers', name: 'Customers', schema: { fields: [field('status', 'dimension')] } },
  ],
  total: 2,
});
const metadata = { total_records: 5, time_range: null, truncated: false, generated_at: '2026-01-01T00:00:00Z' };
const dates = { created_at: '2026-01-01T00:00:00Z', updated_at: '2026-01-01T00:00:00Z' };

describe('a result', () => {
  it('never puts two currencies on one axis', () => {
    const point = (currency: string, value: number, type: string) => ({ value, value_exact: value.toFixed(2), count: 1, dimensions: { type, currency } });
    render(<ResultView title="Money" result={{ data: [point('USD', 5, 'income'), point('EUR', 9, 'income'), point('USD', 3, 'expense')], metadata }} />);
    const [usd, eur] = screen.getAllByRole('figure');
    expect(within(usd).getByText('Income')).toBeInTheDocument();
    expect(within(usd).getByText('Expense')).toBeInTheDocument();
    expect(within(eur).queryByText('Expense')).not.toBeInTheDocument();
    expect(within(screen.getByRole('table')).getAllByRole('row')).toHaveLength(4);
  });

  it('shows a single figure, and says when there is nothing', () => {
    const { rerender } = render(<ResultView title="Count" result={{ data: [{ value: 1500, count: 1500 }], metadata }} />);
    expect(screen.getByText('1,500')).toBeInTheDocument();
    rerender(<ResultView title="Count" result={{ data: [], metadata }} />);
    expect(screen.getByText('No records in this period')).toBeInTheDocument();
  });

  it('reads a line with the keyboard', async () => {
    const data = [1, 2, 3].map((value) => ({ timestamp: `2026-0${value}-01T00:00:00+00:00`, value: value * 10, count: 1 }));
    render(<ResultView title="Growth" result={{ data, metadata }} />);
    await userEvent.tab();
    expect(screen.getByRole('status')).toHaveTextContent('30');
    await userEvent.keyboard('{ArrowLeft}');
    expect(screen.getByRole('status')).toHaveTextContent('20');
  });
});

describe('analytics pages', () => {
  it('offers the fields of the chosen source and sends a runnable aggregation', async () => {
    const server = serve({
      'GET /analytics/data-sources': sources,
      'GET /analytics/aggregations': () => ok({ aggregations: [], total: 0 }),
      'POST /analytics/aggregations': () => ok({}),
    });
    await open('/analytics/aggregations');
    await userEvent.click(await screen.findByRole('button', { name: 'Create Aggregation' }));
    const dialog = screen.getByRole('dialog');
    await userEvent.type(within(dialog).getByLabelText('Name *'), 'Sum');
    await userEvent.selectOptions(await within(dialog).findByLabelText('Data source *'), 'transactions');
    await userEvent.selectOptions(within(dialog).getByLabelText('Calculate *'), 'sum');
    await userEvent.selectOptions(within(dialog).getByLabelText('Measure *'), 'amount');
    await userEvent.click(within(dialog).getByRole('checkbox', { name: 'Type' }));
    expect(within(dialog).queryByRole('checkbox', { name: 'Account id' })).not.toBeInTheDocument();

    // Another source has other fields, so the old choices go.
    await userEvent.selectOptions(within(dialog).getByLabelText('Data source *'), 'customers');
    await userEvent.selectOptions(within(dialog).getByLabelText('Data source *'), 'transactions');
    expect(within(dialog).getByRole('checkbox', { name: 'Type' })).not.toBeChecked();
    await userEvent.selectOptions(within(dialog).getByLabelText('Measure *'), 'amount');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Create Aggregation' }));
    await waitFor(() => expect(server.of('POST', '/analytics/aggregations')[0]?.body).toEqual({ name: 'Sum', data_source: 'transactions', aggregation_type: 'sum', metric: 'amount', dimensions: [] }));
  });

  it('runs a report, shows why a run failed and downloads a finished one under its name', async () => {
    const run = (id: string, status: string, error: string | null = null) => ({ id, status, error, format: 'excel', started_at: '2026-01-01T00:00:00Z' });
    const report = { id: 'r1', name: 'Sales', description: null, type: 'on_demand', data_source: 'transactions', format: ['excel'], schedule: null, next_run_at: null, last_generated_at: null, executions: [run('e1', 'completed'), run('e2', 'failed', 'Too many rows.')], ...dates };
    const server = serve({
      'GET /analytics/data-sources': sources,
      'GET /analytics/reports': () => ok({ reports: [report], total: 1 }),
      'POST /analytics/reports/r1/execute': () => ok(run('e3', 'pending')),
      'GET /analytics/report-executions/e1/download': () => new Response('file'),
    });
    URL.createObjectURL = vi.fn(() => 'blob:x');
    URL.revokeObjectURL = vi.fn();
    let name = '';
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) { name = this.download; });

    await open('/analytics/reports');
    await userEvent.click(await screen.findByTitle('Run and download'));
    expect(screen.getByText('Too many rows.')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Run as Excel' }));
    await waitFor(() => expect(server.of('POST', '/analytics/reports/r1/execute')[0]?.body).toEqual({ format: 'excel' }));
    await userEvent.click(screen.getByRole('button', { name: 'Download' }));
    await waitFor(() => expect(name).toBe('Sales.xlsx'));
    vi.restoreAllMocks();
  });

  it('shows the widgets of a dashboard with their figures or the reason why not', async () => {
    const widget = (id: string) => ({ id, type: 'kpi_card', title: `Widget ${id}`, config: {}, position: { x: 0, y: 0, w: 4, h: 2 } });
    serve({
      'GET /analytics/data-sources': sources,
      'GET /analytics/dashboards/d1': () => ok({ id: 'd1', name: 'Board', description: null, widgets: [widget('a'), widget('b')] }),
      'GET /analytics/dashboards/d1/data': () => ok({ widgets: [{ widget_id: 'a', data: [{ value: 42, count: 42 }], metadata }, { widget_id: 'b', error: 'You do not have access to this data source.' }] }),
    }, VIEWER);
    await open('/analytics/dashboards/d1');
    expect(await screen.findByText('42')).toBeInTheDocument();
    expect(screen.getByText('You do not have access to this data source.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Add widget' })).not.toBeInTheDocument();
  });
});

describe('AI pages', () => {
  it('checks the key through the server and never calls the provider from the browser', async () => {
    const server = serve({
      'GET /ai/assistants': () => ok({ assistants: [], total: 0 }),
      'POST /ai/provider-models': () => fail(502, 'The AI provider rejected the key.'),
      'POST /ai/assistants': () => ok({}),
    });
    await open('/ai/assistants');
    await userEvent.click(await screen.findByRole('button', { name: 'Create Assistant' }));
    const dialog = screen.getByRole('dialog');
    await userEvent.type(within(dialog).getByLabelText('Name *'), 'Helper');
    await userEvent.type(within(dialog).getByLabelText('API key *'), 'test-key');
    await userEvent.click(within(dialog).getByRole('button', { name: /check key/i }));
    expect(await within(dialog).findByRole('alert')).toHaveTextContent('The AI provider rejected the key.');
    expect(within(dialog).getByLabelText('Model *')).toBeDisabled();

    server.handlers['POST /ai/provider-models'] = () => ok({ models: [{ id: 'm1', name: 'Model 1', context_window: null }] });
    await userEvent.click(within(dialog).getByRole('button', { name: /check key/i }));
    await within(dialog).findByRole('option', { name: 'Model 1' });
    await userEvent.selectOptions(within(dialog).getByLabelText('Model *'), 'm1');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Create Assistant' }));
    await waitFor(() => expect(server.of('POST', '/ai/assistants')[0]?.body).toEqual({
      name: 'Helper', provider: 'groq', api_key: 'test-key', model: 'm1', config: { temperature: 0.7, max_tokens: 2048 },
    }));
    const hosts = vi.mocked(fetch).mock.calls.map(([url]) => new URL(String(url)).host);
    expect(new Set(hosts).size).toBe(1);
  });

  it('shows why an analysis is not possible', async () => {
    serve({
      'GET /analytics/data-sources': sources,
      'GET /ai/analytics': () => ok({ analytics: [{ id: 'x', name: 'Trend', type: 'trend_analysis', description: null, data_source: 'transactions', schedule: null, last_run_at: null, ...dates }], total: 1 }),
      'POST /ai/analytics/x/run': () => fail(503, 'AI is not configured.'),
    });
    await open('/ai/analytics');
    await userEvent.click(await screen.findByRole('button', { name: 'Run' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('AI is not configured.');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it('runs a detector and tells what it found', async () => {
    const detector = { id: 'd', name: 'Sales', description: null, data_source: 'transactions', metric: 'amount', algorithm: 'statistical', config: null, enabled: true, ...dates };
    serve({
      'GET /analytics/data-sources': sources,
      'GET /ai/anomaly/detectors': () => ok({ detectors: [detector], total: 1 }),
      'GET /ai/anomaly/anomalies': () => ok({ anomalies: [], total: 0, summary: {} }),
      'POST /ai/anomaly/detectors/d/run': () => ok({ days_checked: 30, anomalies_found: 2 }),
    });
    await open('/ai/anomaly-detection');
    await userEvent.click(await screen.findByRole('button', { name: 'Check now' }));
    expect(await screen.findByText('Sales: 30 days checked, 2 new anomalies.')).toBeInTheDocument();
  });
});
