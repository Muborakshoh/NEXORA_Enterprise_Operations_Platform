/** The start page: figures of the modules that the user may see. */

import { useEffect, useState, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { apiClient } from '../core/api/client';
import type { MoneyAmount, Overview } from '../core/types/business';
import { ErrorAlert } from '../shared/components/ui';
import { useAction } from '../shared/hooks/useAction';
import { formatDateTime, formatMoney, formatNumber, humanize } from '../shared/format';

export function DashboardPage() {
  const [overview, setOverview] = useState<Overview | null>(null);
  const { run, error, isRunning } = useAction();

  const load = () => run(async () => setOverview(await apiClient.get<Overview>('/overview')));
  useEffect(() => {
    void run(async () => setOverview(await apiClient.get<Overview>('/overview')));
  }, [run]);

  const { crm, finance, inventory, infrastructure, security } = overview?.modules ?? {};

  return (
    <div className="space-y-8">
      <div>
        <h1 className="text-2xl font-bold text-text-primary">Dashboard</h1>
        <p className="text-text-muted mt-1">Current state of your organization</p>
      </div>

      <ErrorAlert message={error} onRetry={load} />
      {isRunning && !overview && <p role="status" className="text-text-muted">Loading...</p>}

      {finance && (
        <Section title="Finance">
          <Tile label="Balance" to="/finance/accounts" value={<Money amounts={finance.balances} />} />
          <Tile label="Income this month" to="/finance/transactions" value={<Money amounts={finance.income_this_month} />} />
          <Tile label="Expenses this month" to="/finance/transactions" value={<Money amounts={finance.expenses_this_month} />} />
          <Tile label="Overdue invoices" to="/finance/invoices" value={formatNumber(finance.overdue_invoices)} note={finance.overdue_invoices > 0 && <Money amounts={finance.overdue_amount} />} />
        </Section>
      )}
      {crm && (
        <Section title="CRM">
          <Tile label="Customers" to="/crm/customers" value={formatNumber(crm.customers)} />
          <Tile label="Open leads" to="/crm/leads" value={formatNumber(crm.open_leads)} />
          <Tile label="Open deals" to="/crm/deals" value={formatNumber(crm.open_deals)} />
          <Tile label="Value of open deals" to="/crm/deals" value={<Money amounts={crm.pipeline} />} />
        </Section>
      )}
      {(inventory || infrastructure || security) && (
        <Section title="Operations">
          {inventory && <Tile label="Products" to="/inventory/products" value={formatNumber(inventory.products)} />}
          {inventory && <Tile label="Low stock" to="/inventory/stock" value={formatNumber(inventory.low_stock)} note="Product and warehouse pairs" />}
          {infrastructure && <Tile label="Servers" to="/infrastructure/servers" value={formatNumber(infrastructure.servers)} note={`${infrastructure.servers_with_problems} with problems`} />}
          {infrastructure && <Tile label="Open alerts" to="/infrastructure/alerts" value={formatNumber(infrastructure.open_alerts)} />}
          {security && <Tile label="Active security events" to="/security/events" value={formatNumber(security.active_events)} />}
          {security && <Tile label="Suspicious activity" to="/security/suspicious" value={formatNumber(security.suspicious_activities)} />}
        </Section>
      )}

      {overview?.recent_activity && (
        <section className="bg-surface-1 border border-border-subtle rounded-lg p-6">
          <h2 className="text-lg font-semibold text-text-primary mb-4">Recent activity</h2>
          {overview.recent_activity.length === 0 ? (
            <p className="text-text-muted">No recent activity</p>
          ) : (
            <ul className="space-y-2 text-sm">
              {overview.recent_activity.map((entry) => (
                <li key={entry.id} className="flex flex-wrap justify-between gap-x-4">
                  <span className="text-text-secondary">
                    <span className="text-text-primary">{entry.user_name ?? 'System'}</span>
                    {' · '}{humanize(entry.action)} · {humanize(entry.resource_type)}{entry.resource_name && ` “${entry.resource_name}”`}
                  </span>
                  <span className="text-text-muted">{formatDateTime(entry.created_at)}</span>
                </li>
              ))}
            </ul>
          )}
        </section>
      )}
    </div>
  );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section>
      <h2 className="text-lg font-semibold text-text-primary mb-3">{title}</h2>
      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">{children}</div>
    </section>
  );
}

function Tile({ label, value, note, to }: { label: string; value: ReactNode; note?: ReactNode; to: string }) {
  return (
    <Link to={to} className="block bg-surface-1 border border-border-subtle rounded-lg p-5 hover:border-accent-500">
      <div className="text-sm font-medium text-text-muted">{label}</div>
      <div className="text-2xl font-semibold text-text-primary mt-2">{value}</div>
      {note && <div className="text-sm text-text-muted mt-1">{note}</div>}
    </Link>
  );
}

/** Currencies are never added up. */
function Money({ amounts }: { amounts: MoneyAmount[] }) {
  if (amounts.length === 0) return <>—</>;
  return <>{amounts.map(({ currency, amount }) => <span key={currency} className="block">{formatMoney(amount, currency)}</span>)}</>;
}
