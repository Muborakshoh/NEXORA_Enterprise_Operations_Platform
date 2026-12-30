/** Finance: accounts, categories, transactions, invoices and payments. */

import { ResourcePage, options, type Field, type ResourceConfig } from '../../shared/components/records';
import { account, ActiveStatus, byName, currencyField, customer, Facts, isActiveField, isActiveFilter, Primary, Status } from '../../shared/components/records/common';
import { formatDate, formatDateTime, formatMoney, formatNumber, humanize } from '../../shared/format';
import { resourceApi } from '../../core/api/resources';
import type { Account, Invoice, Payment, Transaction, TransactionCategory, TransactionSummary } from '../../core/types/business';
import { EMPTY_LINE, InvoiceItems } from './InvoiceItems';

const ACCOUNT_TYPES = options('bank', 'cash', 'credit_card', 'savings', 'other');
const TYPES = options('income', 'expense');
const today = () => new Date().toLocaleDateString('en-CA');

const accounts: ResourceConfig<Account> = {
  path: '/accounts',
  listKey: 'accounts',
  title: 'Accounts',
  singular: 'Account',
  description: 'Where the money is; balances change only through transactions',
  manage: 'finance.manage',
  filters: [{ name: 'type', label: 'Type', options: ACCOUNT_TYPES }, isActiveFilter],
  columns: [
    { header: 'Name', render: (row) => <Primary note={row.is_default && 'Default'}>{row.name}</Primary> },
    { header: 'Type', render: (row) => humanize(row.type) },
    { header: 'Status', render: (row) => <ActiveStatus isActive={row.is_active} /> },
    { header: 'Balance', isNumber: true, render: (row) => formatMoney(row.balance, row.currency) },
  ],
  fields: [
    { name: 'name', label: 'Name', required: true },
    { name: 'type', label: 'Type', type: 'select', options: ACCOUNT_TYPES, required: true, initial: 'bank' },
    { ...currencyField, createOnly: true },
    { name: 'opening_balance', label: 'Opening balance', type: 'number', step: '0.01', createOnly: true, help: 'Cannot be changed later.' },
    { name: 'description', label: 'Description', type: 'textarea' },
    { name: 'is_default', label: 'Default account', type: 'checkbox' },
    isActiveField,
  ],
};

const categories: ResourceConfig<TransactionCategory> = {
  path: '/transaction-categories',
  listKey: 'categories',
  title: 'Categories',
  singular: 'Category',
  description: 'What income and expenses are for',
  manage: 'finance.manage',
  filters: [{ name: 'type', label: 'Type', options: TYPES }],
  columns: [
    {
      header: 'Name',
      render: (row) => (
        <span className="inline-flex items-center gap-2 font-medium text-text-primary">
          <span className="w-3 h-3 rounded-full bg-surface-3" style={row.color ? { backgroundColor: row.color } : undefined} />
          {row.name}
        </span>
      ),
    },
    { header: 'Type', render: (row) => <Status value={row.type} /> },
  ],
  fields: [
    { name: 'name', label: 'Name', required: true },
    { name: 'type', label: 'Type', type: 'select', options: TYPES, required: true, initial: 'expense', createOnly: true },
    { name: 'color', label: 'Color', type: 'color', initial: '#3b82f6' },
  ],
};

const transactions: ResourceConfig<Transaction, TransactionSummary[]> = {
  path: '/transactions',
  listKey: 'transactions',
  title: 'Transactions',
  singular: 'Transaction',
  description: 'Money received and spent',
  manage: 'finance.manage',
  filters: [
    { name: 'type', label: 'Type', options: TYPES },
    { name: 'status', label: 'Status', options: options('completed', 'reversed', 'reversal') },
  ],
  columns: [
    { header: 'Date', render: (row) => formatDate(row.date) },
    { header: 'Description', render: (row) => <Primary note={row.reference}>{row.description}</Primary> },
    { header: 'Category', render: (row) => row.category?.name ?? '—' },
    { header: 'Account', render: (row) => row.account?.name ?? '—' },
    { header: 'Status', render: (row) => <Status value={row.status} /> },
    {
      header: 'Amount', isNumber: true,
      render: (row) => <span className={row.type === 'income' ? 'text-green-500' : undefined}>{row.type === 'income' ? '+' : '−'}{formatMoney(row.amount, row.currency)}</span>,
    },
  ],
  summary: (rows) => (
    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
      {rows.map((row) => (
        <div key={row.currency} className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <Facts rows={[
            ['Income', formatMoney(row.total_income, row.currency)],
            ['Expenses', formatMoney(row.total_expense, row.currency)],
            ['Net', <strong key="n">{formatMoney(row.net_amount, row.currency)}</strong>],
          ]} />
        </div>
      ))}
    </div>
  ),
  canEdit: (row) => row.status === 'completed',
  fields: [
    { name: 'type', label: 'Type', type: 'select', options: TYPES, required: true, initial: 'income', createOnly: true },
    { name: 'account_id', label: 'Account', type: 'reference', reference: account, required: true, createOnly: true },
    { name: 'amount', label: 'Amount', type: 'number', step: '0.01', required: true, createOnly: true, help: 'In the currency of the account. Cannot be changed later, only reversed.' },
    { name: 'description', label: 'Description', required: true },
    { name: 'category_id', label: 'Category', type: 'reference', reference: byName('/transaction-categories', 'categories', 'category.name') },
    { name: 'date', label: 'Date', type: 'date', required: true },
    { name: 'reference', label: 'Reference' },
  ],
  remove: {
    label: 'Reverse',
    confirm: () => 'Reverse this transaction? The balance is restored and both entries stay in the books.',
    visible: (row) => row.status === 'completed',
  },
};

const METHODS = options('bank_transfer', 'cash', 'credit_card', 'check', 'other');
const invoicesApi = resourceApi('/invoices', 'invoices');
const paymentsApi = resourceApi('/payments', 'payments');

const paymentFields: Field[] = [
  { name: 'amount', label: 'Amount', type: 'number', step: '0.01', required: true },
  { name: 'method', label: 'Method', type: 'select', options: METHODS, required: true, initial: 'bank_transfer' },
  { name: 'account_id', label: 'Received on', type: 'reference', reference: account, help: 'With an account, the payment is also booked as income.' },
  { name: 'paid_at', label: 'Paid on', type: 'date' },
  { name: 'reference', label: 'Reference' },
  { name: 'notes', label: 'Notes', type: 'textarea' },
];

const isPayable = (row: Invoice) => row.status === 'sent' || row.status === 'partially_paid';

const invoices: ResourceConfig<Invoice> = {
  path: '/invoices',
  listKey: 'invoices',
  title: 'Invoices',
  singular: 'Invoice',
  description: 'What customers have to pay',
  manage: 'finance.manage',
  filters: [
    { name: 'status', label: 'Status', options: options('draft', 'sent', 'partially_paid', 'paid', 'cancelled') },
    { name: 'overdue', label: 'Due', options: [{ value: 'true', label: 'Overdue' }] },
  ],
  columns: [
    { header: 'Number', render: (row) => <Primary note={row.customer?.name}>{row.invoice_number}</Primary> },
    { header: 'Issued', render: (row) => formatDate(row.issue_date) },
    { header: 'Due', render: (row) => formatDate(row.due_date) },
    { header: 'Status', render: (row) => <Status value={row.is_overdue ? 'overdue' : row.status} /> },
    { header: 'Paid', isNumber: true, render: (row) => formatMoney(row.paid_amount, row.currency) },
    { header: 'Total', isNumber: true, render: (row) => formatMoney(row.total, row.currency) },
  ],
  canEdit: (row) => row.status === 'draft',
  fields: [
    { name: 'customer_id', label: 'Customer', type: 'reference', reference: customer, required: true },
    currencyField,
    { name: 'issue_date', label: 'Issue date', type: 'date', required: true },
    { name: 'due_date', label: 'Due date', type: 'date', required: true },
    { name: 'items', label: 'Items', type: 'custom', required: true, initial: [EMPTY_LINE], render: (props) => <InvoiceItems {...props} /> },
    { name: 'discount_rate', label: 'Discount, %', type: 'number', step: '0.01', required: true, initial: 0 },
    { name: 'tax_rate', label: 'Tax, %', type: 'number', step: '0.01', required: true, initial: 0 },
    { name: 'notes', label: 'Notes', type: 'textarea' },
    { name: 'terms', label: 'Terms', type: 'textarea' },
  ],
  actions: [
    {
      label: 'Mark as sent',
      visible: (row) => row.status === 'draft',
      confirm: (row) => `Mark ${row.invoice_number} as sent? It can no longer be edited. The platform does not e-mail it.`,
      run: (row) => invoicesApi.run(row.id, 'send'),
    },
    {
      label: 'Record payment',
      visible: isPayable,
      form: {
        submitLabel: 'Record payment',
        fields: (row) => paymentFields.map((field) =>
          field.name === 'amount' ? { ...field, initial: (Number(row.total) - Number(row.paid_amount)).toFixed(2), help: `In ${row.currency}.` } : field),
      },
      run: (row, data, attempt) => paymentsApi.create({ ...data, invoice_id: row.id }, attempt),
    },
    {
      label: 'Cancel',
      visible: (row) => row.status === 'draft' || row.status === 'sent',
      confirm: (row) => `Cancel ${row.invoice_number}? This cannot be undone.`,
      run: (row) => invoicesApi.run(row.id, 'cancel'),
    },
  ],
  remove: { label: 'Delete', confirm: (row) => `Delete ${row.invoice_number}?`, visible: (row) => row.status === 'draft' },
  details: (row) => <InvoiceDetails invoice={row} />,
};

function InvoiceDetails({ invoice }: { invoice: Invoice }) {
  const money = (amount: string | number) => formatMoney(amount, invoice.currency);

  return (
    <div className="space-y-6 text-sm">
      <Facts rows={[
        ['Number', invoice.invoice_number], ['Customer', invoice.customer?.name], ['Issued', formatDate(invoice.issue_date)],
        ['Due', formatDate(invoice.due_date)], ['Status', <Status key="s" value={invoice.is_overdue ? 'overdue' : invoice.status} />],
      ]} />
      <table className="w-full">
        <thead><tr className="text-left text-text-muted"><th>Item</th><th className="text-right">Quantity</th><th className="text-right">Price</th><th className="text-right">Total</th></tr></thead>
        <tbody>
          {invoice.items.map((item, index) => (
            <tr key={index} className="border-t border-border-subtle">
              <td className="py-2">{item.description}</td>
              <td className="py-2 text-right tabular-nums">{formatNumber(item.quantity)}</td>
              <td className="py-2 text-right tabular-nums">{money(item.unit_price)}</td>
              <td className="py-2 text-right tabular-nums">{money(item.total)}</td>
            </tr>
          ))}
        </tbody>
      </table>
      <Facts rows={[
        ['Subtotal', money(invoice.subtotal)], [`Discount (${formatNumber(invoice.discount_rate)}%)`, money(invoice.discount_amount)],
        [`Tax (${formatNumber(invoice.tax_rate)}%)`, money(invoice.tax_amount)], ['Total', <strong key="t">{money(invoice.total)}</strong>],
        ['Paid', money(invoice.paid_amount)], ['Notes', invoice.notes], ['Terms', invoice.terms],
      ]} />
      {!!invoice.payments?.length && (
        <div>
          <h3 className="font-medium text-text-primary mb-2">Payments</h3>
          <ul className="space-y-1">
            {invoice.payments.map((payment) => (
              <li key={payment.id} className="flex justify-between gap-4">
                <span>{formatDate(payment.paid_at)} · {humanize(payment.method)}</span>
                <span className="flex items-center gap-2 tabular-nums">{money(payment.amount)} <Status value={payment.status} /></span>
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  );
}

const payments: ResourceConfig<Payment> = {
  path: '/payments',
  listKey: 'payments',
  title: 'Payments',
  singular: 'Payment',
  description: 'Money received for invoices',
  manage: 'finance.manage',
  filters: [
    { name: 'status', label: 'Status', options: options('completed', 'refunded') },
    { name: 'method', label: 'Method', options: METHODS },
  ],
  columns: [
    { header: 'Paid', render: (row) => formatDateTime(row.paid_at) },
    { header: 'Invoice', render: (row) => <Primary note={row.customer?.name}>{row.invoice?.invoice_number ?? '—'}</Primary> },
    { header: 'Method', render: (row) => <Primary note={row.reference}>{humanize(row.method)}</Primary> },
    { header: 'Status', render: (row) => <Status value={row.status} /> },
    { header: 'Amount', isNumber: true, render: (row) => formatMoney(row.amount, row.currency) },
  ],
  fields: [
    {
      name: 'invoice_id', label: 'Invoice', type: 'reference', required: true,
      reference: {
        path: '/invoices', key: 'invoices', params: { status: 'sent,partially_paid' },
        label: (row: Invoice) => `${row.invoice_number} — ${row.customer?.name ?? ''}, open ${formatMoney(Number(row.total) - Number(row.paid_amount), row.currency)}`,
      },
    },
    ...paymentFields,
  ],
  canEdit: false,
  remove: false,
  actions: [{
    label: 'Refund',
    visible: (row) => row.status === 'completed',
    confirm: (row) => `Refund ${formatMoney(row.amount, row.currency)}? The invoice is open again, and a booked income is reversed.`,
    run: (row) => paymentsApi.run(row.id, 'refund'),
  }],
};

const withToday = <T extends { id: string }, S>(config: ResourceConfig<T, S>, name: string): ResourceConfig<T, S> => ({
  ...config,
  fields: config.fields?.map((field) => (field.name === name ? { ...field, initial: today() } : field)),
});

export const AccountsPage = () => <ResourcePage config={accounts} />;
export const CategoriesPage = () => <ResourcePage config={categories} />;
export const TransactionsPage = () => <ResourcePage config={withToday(transactions, 'date')} />;
export const InvoicesPage = () => <ResourcePage config={withToday(invoices, 'issue_date')} />;
export const PaymentsPage = () => <ResourcePage config={payments} />;
