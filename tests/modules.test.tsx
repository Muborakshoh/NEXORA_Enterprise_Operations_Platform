/** Business pages, dashboard, members and account of the real app against a stubbed HTTP server. */

import { describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { router } from '../src/app/routes';
import { NAVIGATION } from '../src/app/routes/navigation';
import { tokenManager } from '../src/core/api/client';
import { fail, ok, open, OWNER, serve, VIEWER } from './server';

const customer = { id: 'c1', name: 'Ada', email: 'ada@example.test', phone: null, company: 'Acme', position: null, status: 'active', assigned_to: 'u9', assigned_user: { id: 'u9', name: 'Old Colleague' }, created_at: '2026-01-01T00:00:00Z' };
const members = () => ok({ members: [{ id: 'u1', name: 'Jane Roe', email: 'jane@example.test', role: 'owner', last_login_at: null, joined_at: '2026-01-01T00:00:00Z' }], total: 1 });

describe('the sidebar', () => {
  it('leads only to pages that exist and shows what the role allows', async () => {
    serve({}, VIEWER);
    await open('/profile');
    const links = (await screen.findAllByRole('link')).map((link) => link.getAttribute('href'));
    expect(links).toContain('/crm/customers');
    expect(links).not.toContain('/security/audit');
    expect(links).not.toContain('/admin/invitations');

    for (const { path } of NAVIGATION.flatMap((section) => section.links)) {
      await router.navigate(path);
      expect(router.state.matches.at(-1)?.route.path).toBe(path);
    }
  });
});

describe('a record page', () => {
  it('creates a record and shows what the server rejects at the field', async () => {
    let created = false;
    const server = serve({
      'GET /customers': () => ok({ customers: created ? [customer] : [], total: created ? 1 : 0 }),
      'GET /organization/members': members,
      'POST /customers': () => fail(422, 'Invalid', { email: ['This email is taken.'], other: ['Something else.'] }),
    });
    await open('/crm/customers');
    expect(await screen.findByText('No customers yet')).toBeInTheDocument();

    await userEvent.click(screen.getAllByRole('button', { name: 'New customer' })[0]);
    const dialog = screen.getByRole('dialog', { name: 'New customer' });
    await userEvent.type(within(dialog).getByLabelText('Name *'), 'Ada');
    await userEvent.type(within(dialog).getByLabelText('Email *'), 'ada@example.test');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Create' }));
    expect(await within(dialog).findByText('This email is taken.')).toBeInTheDocument();
    expect(within(dialog).getByRole('alert')).toHaveTextContent('Something else.');

    server.handlers['POST /customers'] = () => { created = true; return ok(customer); };
    await userEvent.click(within(dialog).getByRole('button', { name: 'Create' }));
    expect(await screen.findByText('Acme')).toBeInTheDocument();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();

    const [first, second] = server.of('POST', '/customers');
    expect(first.body).toEqual({ name: 'Ada', email: 'ada@example.test', status: 'prospect' });
    // A repeated attempt keeps its key.
    expect(second.headers['idempotency-key']).toBe(first.headers['idempotency-key']);
  });

  it('sends only the changes, and keeps a choice that is not among the loaded ones', async () => {
    const server = serve({
      'GET /customers': () => ok({ customers: [customer], total: 1 }),
      'GET /organization/members': members,
      'PUT /customers/c1': () => ok(customer),
    });
    await open('/crm/customers');
    await userEvent.click(await screen.findByRole('button', { name: 'Edit' }));
    expect(await screen.findByRole('option', { name: 'Jane Roe (jane@example.test)' })).toBeInTheDocument();
    expect(screen.getByLabelText('Assigned to')).toHaveDisplayValue('Old Colleague');

    await userEvent.type(screen.getByLabelText('Phone'), '123');
    await userEvent.clear(screen.getByLabelText('Company'));
    await userEvent.click(screen.getByRole('button', { name: 'Save' }));
    await waitFor(() => expect(server.of('PUT', '/customers/c1')).toHaveLength(1));
    expect(server.of('PUT', '/customers/c1')[0].body).toEqual({ phone: '123', company: null });
  });

  it('offers no changes to a viewer and filters on the server', async () => {
    const server = serve({ 'GET /customers': () => ok({ customers: [customer], total: 1 }) }, VIEWER);
    await open('/crm/customers');
    await screen.findByText('Acme');
    for (const name of ['New customer', 'Edit', 'Delete']) expect(screen.queryByRole('button', { name })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'View' })).toBeInTheDocument();

    await userEvent.selectOptions(screen.getByLabelText('Status'), 'active');
    await waitFor(() => expect(server.of('GET', '/customers').at(-1)?.params.get('status')).toBe('active'));
  });

  it('shows why an action failed', async () => {
    vi.stubGlobal('confirm', () => true);
    serve({ 'GET /customers': () => ok({ customers: [customer], total: 1 }), 'DELETE /customers/c1': () => fail(409, 'The customer has invoices.') });
    await open('/crm/customers');
    await userEvent.click(await screen.findByRole('button', { name: 'Delete' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('The customer has invoices.');
  });
});

describe('invoices', () => {
  const invoice = { id: 'i1', invoice_number: 'INV-1', status: 'sent', is_overdue: false, currency: 'EUR', total: '100.10', paid_amount: '40.05', issue_date: '2026-01-01', due_date: '2026-02-01', items: [], customer: { id: 'c1', name: 'Ada' } };

  it('builds an invoice with several items', async () => {
    const server = serve({
      'GET /invoices': () => ok({ invoices: [], total: 0 }),
      'GET /customers': () => ok({ customers: [customer], total: 1 }),
      'POST /invoices': () => ok(invoice),
    });
    await open('/finance/invoices');
    await userEvent.click((await screen.findAllByRole('button', { name: 'New invoice' }))[0]);
    await screen.findByRole('option', { name: 'Ada — Acme' });
    await userEvent.selectOptions(screen.getByLabelText('Customer *'), 'c1');
    await userEvent.type(screen.getByLabelText('Description 1'), 'Work');
    await userEvent.type(screen.getByLabelText('Unit price 1'), '10.5');
    await userEvent.click(screen.getByRole('button', { name: 'Add item' }));
    await userEvent.type(screen.getByLabelText('Description 2'), 'Parts');
    await userEvent.type(screen.getByLabelText('Unit price 2'), '2');
    expect(screen.getByText(/About USD.12\.50/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Create' }));

    await waitFor(() => expect(server.of('POST', '/invoices')).toHaveLength(1));
    expect(server.of('POST', '/invoices')[0].body).toMatchObject({
      customer_id: 'c1', currency: 'USD', tax_rate: 0,
      items: [{ description: 'Work', quantity: 1, unit_price: '10.5' }, { description: 'Parts', quantity: 1, unit_price: '2' }],
    });
  });

  it('records a payment of what is still open; a sent invoice cannot be edited', async () => {
    const server = serve({
      'GET /invoices': () => ok({ invoices: [invoice], total: 1 }),
      'GET /accounts': () => ok({ accounts: [], total: 0 }),
      'POST /payments': () => ok({}),
    });
    await open('/finance/invoices');
    await userEvent.click(await screen.findByRole('button', { name: 'Record payment' }));
    expect(screen.queryByRole('button', { name: 'Edit' })).not.toBeInTheDocument();
    const dialog = screen.getByRole('dialog');
    expect(within(dialog).getByLabelText('Amount *')).toHaveValue(60.05);
    await userEvent.click(within(dialog).getByRole('button', { name: 'Record payment' }));
    await waitFor(() => expect(server.of('POST', '/payments')[0]?.body).toEqual({ amount: 60.05, method: 'bank_transfer', invoice_id: 'i1' }));
  });
});

describe('the dashboard', () => {
  it('shows the figures of the server and only the modules in its answer', async () => {
    serve({
      'GET /overview': () => ok({
        modules: { finance: { balances: [{ currency: 'USD', amount: '1234.50' }, { currency: 'EUR', amount: '7.00' }], income_this_month: [], expenses_this_month: [], overdue_invoices: 3, overdue_amount: [{ currency: 'USD', amount: '9.99' }] } },
        recent_activity: null,
      }),
    });
    await open('/');
    expect(await screen.findByText(/USD.1,234\.50/)).toBeInTheDocument();
    expect(screen.getByText(/EUR.7\.00/)).toBeInTheDocument();
    expect(screen.queryByText('Open leads')).not.toBeInTheDocument();
    expect(screen.queryByText('Recent activity')).not.toBeInTheDocument();
  });

  it('shows an error instead of zeros', async () => {
    serve({ 'GET /overview': () => fail(500, 'Server Error') });
    await open('/');
    expect(await screen.findByRole('alert')).toHaveTextContent('Server Error');
    expect(screen.queryByText('Customers', { selector: 'main *' })).not.toBeInTheDocument();
  });
});

describe('invitations', () => {
  it('shows the link of a new invitation once', async () => {
    serve({
      'GET /organization/invitations': () => ok({ invitations: [], total: 0 }),
      'POST /organization/invitations': () => ok({ id: 'n1', email: 'new@example.test', role: 'member', expires_at: '2099-01-01T00:00:00Z', token: 'tok' }),
    });
    await open('/admin/invitations');
    await userEvent.click((await screen.findAllByRole('button', { name: 'New invitation' }))[0]);
    await userEvent.type(screen.getByLabelText('Email *'), 'new@example.test');
    await userEvent.click(screen.getByRole('button', { name: 'Create' }));
    expect(await screen.findByLabelText('Link')).toHaveValue(`${window.location.origin}/accept-invitation#tok`);
    await userEvent.click(screen.getByRole('button', { name: 'Close' }));
    expect(screen.queryByLabelText('Link')).not.toBeInTheDocument();
  });

  it('creates the account and signs in', async () => {
    const server = serve({
      'POST /auth/invitation': () => ok({ email: 'new@example.test', role: 'member', organization_name: 'Acme' }),
      'POST /auth/accept-invitation': () => ok({ user: { ...OWNER, role: 'member' }, token: 'fresh', expires_at: '2099-01-01T00:00:00Z' }),
      'GET /overview': () => ok({ modules: {}, recent_activity: null }),
    }, null);
    await open('/accept-invitation#tok');
    expect(await screen.findByText('Acme')).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('Full name'), 'New Person');
    await userEvent.type(screen.getByLabelText('Password'), 'Secret123');
    await userEvent.type(screen.getByLabelText('Confirm password'), 'Secret123');
    await userEvent.click(screen.getByRole('button', { name: 'Create account' }));

    await waitFor(() => expect(router.state.location.pathname).toBe('/'));
    expect(router.state.location.hash).toBe('');
    expect(tokenManager.getAccessToken()).toBe('fresh');
    expect(server.of('POST', '/auth/accept-invitation')[0].body).toEqual({ token: 'tok', name: 'New Person', password: 'Secret123', password_confirmation: 'Secret123' });
  });

  it('explains a link that does not work', async () => {
    serve({ 'POST /auth/invitation': () => fail(404, 'x') }, null);
    await open('/accept-invitation#old');
    expect(await screen.findByRole('alert')).toHaveTextContent(/has expired or was already used/);
  });
});

describe('members', () => {
  it('lets an admin change only members and viewers', async () => {
    const person = (id: string, role: string) => ({ id, name: `Person ${id}`, email: `${id}@example.test`, role, last_login_at: null, joined_at: '2026-01-01T00:00:00Z' });
    const server = serve({
      'GET /organization/members': () => ok({ members: [person('boss', 'owner'), person('u1', 'admin'), person('m', 'member')], total: 3 }),
      'PATCH /organization/members/m': () => ok(person('m', 'viewer')),
    }, { ...OWNER, role: 'admin' });
    await open('/admin/members');
    await userEvent.click(await screen.findByRole('button', { name: 'Change role' }));
    const select = screen.getByLabelText('Role of Person m *');
    expect(within(select).queryByRole('option', { name: 'Admin' })).not.toBeInTheDocument();
    await userEvent.selectOptions(select, 'viewer');
    await userEvent.click(screen.getByRole('button', { name: 'Save' }));
    await waitFor(() => expect(server.of('PATCH', '/organization/members/m')[0]?.body).toEqual({ role: 'viewer' }));
  });
});

describe('the profile', () => {
  it('renames the user everywhere and shows a wrong password at its field', async () => {
    serve({
      'PATCH /auth/user': () => ok({ ...OWNER, name: 'Ann Poe' }),
      'PUT /auth/password': () => fail(422, 'x', { current_password: ['The password is incorrect.'] }),
    });
    await open('/profile');
    const name = await screen.findByLabelText('Name');
    await userEvent.clear(name);
    await userEvent.type(name, 'Ann Poe');
    await userEvent.click(screen.getByRole('button', { name: 'Save name' }));
    expect(await screen.findByText('AP')).toBeInTheDocument();

    for (const label of ['Current password', 'New password', 'Confirm new password']) await userEvent.type(screen.getByLabelText(label), 'Secret123');
    await userEvent.click(screen.getByRole('button', { name: 'Change password' }));
    expect(await screen.findByText('The password is incorrect.')).toBeInTheDocument();
    expect(screen.queryByText(/was changed/)).not.toBeInTheDocument();
  });
});
