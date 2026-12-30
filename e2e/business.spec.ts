import { expect, make, test } from './fixtures';

test('a lead becomes a customer with a deal', async ({ ui }) => {
  const { page } = ui;
  await ui.create('/crm/leads', 'New lead', { 'Title *': 'Big one', 'Contact name *': 'Bob', 'Contact email *': 'bob@example.com', 'Expected value': '500' });
  await page.getByRole('button', { name: 'Convert' }).click();
  await expect(page.getByRole('button', { name: 'Convert' })).toHaveCount(0);
  await page.goto('/crm/deals');
  await expect(page.getByRole('row', { name: /Big one/ })).toContainText('Bob');
  await page.goto('/crm/customers');
  await expect(page.getByRole('row', { name: /bob@example.com/ })).toBeVisible();
});

test('an invoice is sent, partly paid and refunded, and the account follows', async ({ ui, api }) => {
  const { page } = ui;
  await ui.create('/crm/customers', 'New customer', { 'Name *': 'Ada', 'Email *': 'ada@example.com' });
  await ui.create('/finance/accounts', 'New account', { 'Name *': 'Bank EUR', 'Currency *': 'EUR', 'Opening balance': '100' });
  await ui.create('/finance/invoices', 'New invoice', {
    'Customer *': 'Ada', 'Currency *': 'EUR', 'Due date *': '2099-02-01',
    'Description 1': 'Consulting', 'Quantity 1': '2', 'Unit price 1': '150.25', 'Tax, % *': '20',
  });
  await page.getByRole('button', { name: 'Mark as sent' }).click();
  await page.getByRole('button', { name: 'Record payment' }).click();
  await expect(ui.dialog.getByLabel('Amount *')).toHaveValue('360.60');
  await ui.fill({ 'Amount *': '100', 'Received on': 'Bank EUR' });
  await ui.submit('Record payment');
  await expect(page.getByRole('row', { name: /Ada/ })).toContainText('Partially paid');

  const balance = async () => {
    const { data } = await (await api.get('/api/v1/accounts?search=Bank EUR')).json();
    return data.accounts[0].balance;
  };
  expect(Number(await balance())).toBe(200);
  await page.goto('/finance/payments');
  await page.getByRole('button', { name: 'Refund' }).click();
  await expect(page.getByRole('row', { name: /Refunded/ })).toBeVisible();
  expect(Number(await balance())).toBe(100);
});

test('goods are received, moved and reported as low', async ({ ui }) => {
  const { page } = ui;
  await ui.create('/inventory/products', 'New product', { 'SKU *': 'A-1', 'Name *': 'Bolt', 'Cost price *': '1', 'Selling price *': '2.5' });
  await ui.create('/inventory/warehouses', 'New warehouse', { 'Name *': 'North', 'Code *': 'N', City: 'Oslo' });
  await ui.create('/inventory/warehouses', 'New warehouse', { 'Name *': 'South', 'Code *': 'S' });
  await ui.create('/inventory/movements', 'New movement', { 'Product *': 'Bolt', 'Warehouse *': 'North', 'Quantity *': '20' });
  await ui.create('/inventory/movements', 'Transfer', { 'Product *': 'Bolt', 'From *': 'North', 'To *': 'South', 'Quantity *': '5' }, 'Transfer');
  await page.goto('/inventory/stock');
  await page.getByRole('row', { name: /South/ }).getByRole('button', { name: 'Edit' }).click();
  await ui.fill({ 'Reorder at *': '10', 'Maximum level *': '50' });
  await ui.submit('Save');
  await expect(page.getByRole('row', { name: /South/ })).toContainText('Low');
});

test('a server that is down raises an alert', async ({ ui }) => {
  const { page } = ui;
  await ui.create('/infrastructure/servers', 'New server', {
    'Name *': 'web-1', 'Hostname *': 'web-1.example.com', 'IP address *': '192.0.2.10', 'Operating system *': 'Ubuntu', 'Version *': '24.04',
    'Status *': 'Offline', 'CPU cores *': '4', 'Memory, GB *': '16', 'Disk, GB *': '200',
  });
  await page.goto('/infrastructure/alerts');
  await page.getByRole('button', { name: 'Acknowledge' }).click();
  await expect(page.getByRole('button', { name: 'Acknowledge' })).toHaveCount(0);
  await page.getByRole('button', { name: 'Resolve' }).click();
  await expect(page.getByRole('button', { name: 'Resolve' })).toHaveCount(0);
});

test('requests at the same moment neither oversell nor book twice', async ({ api }) => {
  const product = await make(api, '/products', { sku: 'RACE', name: 'Race', unit: 'pcs', cost_price: 1, selling_price: 2 });
  const warehouse = await make(api, '/warehouses', { name: 'Race', code: 'RACE' });
  const move = (type: string, quantity: number) =>
    api.post('/api/v1/stock-movements', { data: { product_id: product.id, warehouse_id: warehouse.id, type, quantity } });
  expect((await move('purchase', 20)).status()).toBe(201);
  const sales = await Promise.all(Array.from({ length: 12 }, () => move('sale', 5)));
  expect(sales.filter((response) => response.status() === 201)).toHaveLength(4);
  expect(sales.filter((response) => response.status() >= 500)).toHaveLength(0);

  const account = await make(api, '/accounts', { name: 'Race', type: 'bank', currency: 'USD' });
  const data = { account_id: account.id, type: 'income', amount: 10, description: 'Once', date: '2026-01-01' };
  const bookings = await Promise.all(Array.from({ length: 8 }, () =>
    api.post('/api/v1/transactions', { data, headers: { 'Idempotency-Key': 'the-same-key' } })));
  const ids = await Promise.all(bookings.map(async (response) => (await response.json()).data?.id));
  expect(new Set(ids).size, JSON.stringify(bookings.map((response) => response.status()))).toBe(1);

  await Promise.all(Array.from({ length: 10 }, () => api.post('/api/v1/transactions', { data })));
  const { data: after } = await (await api.get(`/api/v1/accounts/${account.id}`)).json();
  expect(Number(after.balance)).toBe(110);
});
