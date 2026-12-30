/** Pieces that several modules share. */

import { humanize } from '../../format';
import { Badge } from '../ui';
import type { Field, Reference } from './fields';

type Tone = 'default' | 'success' | 'warning' | 'danger' | 'info';

const TONES: Record<string, Tone> = {
  active: 'success', prospect: 'info', churned: 'danger',
  new: 'info', contacted: 'info', qualified: 'success', converted: 'success',
  medium: 'info', high: 'warning', urgent: 'danger',
  open: 'info', won: 'success', lost: 'danger',
  completed: 'success', refunded: 'warning', income: 'success', expense: 'warning',
  sent: 'info', partially_paid: 'warning', paid: 'success', overdue: 'danger',
  online: 'success', running: 'success', warning: 'warning', maintenance: 'info', stopped: 'warning',
  offline: 'danger', error: 'danger', critical: 'danger', acknowledged: 'warning', resolved: 'success', info: 'info',
};

export function Status({ value }: { value: string }) {
  return <Badge variant={TONES[value] ?? 'default'}>{humanize(value)}</Badge>;
}

export function ActiveStatus({ isActive }: { isActive: boolean }) {
  return <Badge variant={isActive ? 'success' : 'default'}>{isActive ? 'Active' : 'Inactive'}</Badge>;
}

/** Main text of a row with a quieter line below it. */
export function Primary({ children, note }: { children: React.ReactNode; note?: React.ReactNode }) {
  return (
    <>
      <div className="font-medium text-text-primary">{children}</div>
      {note && <div className="text-xs text-text-muted">{note}</div>}
    </>
  );
}

export function Facts({ rows }: { rows: [string, React.ReactNode][] }) {
  return (
    <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
      {rows.map(([label, value]) => (
        <div key={label} className="contents">
          <dt className="text-text-muted">{label}</dt>
          <dd className="text-text-primary break-words">{value ?? '—'}</dd>
        </div>
      ))}
    </dl>
  );
}

const named = (row: { name: string }) => row.name;

export const colleague = (current: string): Reference => ({
  path: '/organization/members', key: 'members', label: (row: { name: string; email: string }) => `${row.name} (${row.email})`, current,
});
export const customer: Reference = {
  path: '/customers', key: 'customers', label: (row: { name: string; company: string | null }) => (row.company ? `${row.name} — ${row.company}` : row.name), current: 'customer.name',
};
export const product: Reference = {
  path: '/products', key: 'products', label: (row: { name: string; sku: string }) => `${row.name} (${row.sku})`, current: 'product.name',
};
export const warehouse: Reference = {
  path: '/warehouses', key: 'warehouses', params: { is_active: true }, label: named, current: 'warehouse.name',
};
export const account: Reference = {
  path: '/accounts', key: 'accounts', params: { is_active: true },
  label: (row: { name: string; currency: string }) => `${row.name} (${row.currency})`, current: 'account.name',
};
export const byName = (path: string, key: string, current: string, params?: Record<string, unknown>): Reference => ({
  path, key, params, label: named, current,
});

export const currencyField: Field = {
  name: 'currency', label: 'Currency', required: true, initial: 'USD', placeholder: 'USD', help: 'Three capital letters, such as USD or EUR.',
};
export const isActiveField: Field = { name: 'is_active', label: 'Active', type: 'checkbox', initial: true };
export const isActiveFilter = {
  name: 'is_active', label: 'Active', options: [{ value: 'true', label: 'Active' }, { value: 'false', label: 'Inactive' }],
};
