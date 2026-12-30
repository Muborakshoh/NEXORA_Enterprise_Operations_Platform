/** CRM: customers, leads and deals. */

import { ResourcePage, options, type ResourceConfig } from '../../shared/components/records';
import { colleague, currencyField, customer, Facts, Primary, Status } from '../../shared/components/records/common';
import { formatDate, formatDateTime, formatMoney, humanize } from '../../shared/format';
import { resourceApi } from '../../core/api/resources';
import type { Customer, Deal, Lead } from '../../core/types/business';

const CUSTOMER_STATUSES = options('prospect', 'active', 'inactive', 'churned');

const customers: ResourceConfig<Customer> = {
  path: '/customers',
  listKey: 'customers',
  title: 'Customers',
  singular: 'Customer',
  description: 'People and companies you work with',
  manage: 'crm.manage',
  filters: [{ name: 'status', label: 'Status', options: CUSTOMER_STATUSES }],
  columns: [
    { header: 'Name', render: (row) => <Primary note={row.position}>{row.name}</Primary> },
    { header: 'Company', render: (row) => row.company ?? '—' },
    { header: 'Contact', render: (row) => <Primary note={row.phone}>{row.email}</Primary> },
    { header: 'Status', render: (row) => <Status value={row.status} /> },
    { header: 'Assigned to', render: (row) => row.assigned_user?.name ?? '—' },
  ],
  fields: [
    { name: 'name', label: 'Name', required: true },
    { name: 'email', label: 'Email', type: 'email', required: true },
    { name: 'phone', label: 'Phone' },
    { name: 'company', label: 'Company' },
    { name: 'position', label: 'Position' },
    { name: 'status', label: 'Status', type: 'select', options: CUSTOMER_STATUSES, required: true, initial: 'prospect' },
    { name: 'assigned_to', label: 'Assigned to', type: 'reference', reference: colleague('assigned_user.name') },
  ],
  details: (row) => (
    <Facts rows={[
      ['Name', row.name], ['Email', row.email], ['Phone', row.phone], ['Company', row.company], ['Position', row.position],
      ['Status', <Status key="s" value={row.status} />], ['Assigned to', row.assigned_user?.name],
      ['Leads', row.leads_count], ['Deals', row.deals_count], ['Invoices', row.invoices_count], ['Created', formatDateTime(row.created_at)],
    ]} />
  ),
};

const LEAD_STATUSES = options('new', 'contacted', 'qualified', 'unqualified');
const PRIORITIES = options('low', 'medium', 'high', 'urgent');
const SOURCES = options('website', 'referral', 'cold_call', 'email', 'social_media', 'event', 'partner', 'other');

const leads: ResourceConfig<Lead> = {
  path: '/leads',
  listKey: 'leads',
  title: 'Leads',
  singular: 'Lead',
  description: 'Possible business that is not a deal yet',
  manage: 'crm.manage',
  filters: [
    { name: 'status', label: 'Status', options: [...LEAD_STATUSES, ...options('converted')] },
    { name: 'priority', label: 'Priority', options: PRIORITIES },
    { name: 'source', label: 'Source', options: SOURCES },
  ],
  columns: [
    { header: 'Lead', render: (row) => <Primary note={humanize(row.source)}>{row.title}</Primary> },
    { header: 'Contact', render: (row) => <Primary note={row.contact_email}>{row.contact_name}</Primary> },
    { header: 'Status', render: (row) => <Status value={row.status} /> },
    { header: 'Priority', render: (row) => <Status value={row.priority} /> },
    { header: 'Assigned to', render: (row) => row.assigned_user?.name ?? '—' },
    { header: 'Value', isNumber: true, render: (row) => formatMoney(row.value, row.currency) },
  ],
  canEdit: (row) => row.status !== 'converted',
  fields: [
    { name: 'title', label: 'Title', required: true },
    { name: 'contact_name', label: 'Contact name', required: true },
    { name: 'contact_email', label: 'Contact email', type: 'email', required: true },
    { name: 'contact_phone', label: 'Contact phone' },
    { name: 'company', label: 'Company' },
    { name: 'source', label: 'Source', type: 'select', options: SOURCES, required: true, initial: 'website' },
    { name: 'status', label: 'Status', type: 'select', options: LEAD_STATUSES, required: true, initial: 'new' },
    { name: 'priority', label: 'Priority', type: 'select', options: PRIORITIES, required: true, initial: 'medium' },
    { name: 'value', label: 'Expected value', type: 'number', step: '0.01' },
    currencyField,
    { name: 'expected_close_date', label: 'Expected close date', type: 'date' },
    { name: 'assigned_to', label: 'Assigned to', type: 'reference', reference: colleague('assigned_user.name') },
    { name: 'description', label: 'Description', type: 'textarea' },
  ],
  actions: [{
    label: 'Convert',
    visible: (row) => row.status !== 'converted',
    confirm: (row) => `Turn “${row.title}” into a deal? A customer is created unless one with this email exists.`,
    run: (row) => leadsApi.run(row.id, 'convert'),
  }],
};

const STAGES = options('prospecting', 'qualification', 'proposal', 'negotiation', 'closed_won', 'closed_lost');

const deals: ResourceConfig<Deal> = {
  path: '/deals',
  listKey: 'deals',
  title: 'Deals',
  singular: 'Deal',
  description: 'Sales in progress and their outcome',
  manage: 'crm.manage',
  filters: [
    { name: 'stage', label: 'Stage', options: STAGES },
    { name: 'status', label: 'Status', options: options('open', 'won', 'lost') },
  ],
  columns: [
    { header: 'Deal', render: (row) => <Primary note={row.customer?.name}>{row.title}</Primary> },
    { header: 'Stage', render: (row) => humanize(row.stage) },
    { header: 'Status', render: (row) => <Status value={row.status} /> },
    { header: 'Owner', render: (row) => row.owner?.name ?? '—' },
    { header: 'Expected close', render: (row) => formatDate(row.expected_close_date) },
    { header: 'Probability', isNumber: true, render: (row) => `${row.probability}%` },
    { header: 'Amount', isNumber: true, render: (row) => formatMoney(row.amount, row.currency) },
  ],
  fields: [
    { name: 'title', label: 'Title', required: true },
    { name: 'customer_id', label: 'Customer', type: 'reference', reference: customer, required: true },
    { name: 'amount', label: 'Amount', type: 'number', step: '0.01', required: true },
    currencyField,
    { name: 'stage', label: 'Stage', type: 'select', options: STAGES, required: true, initial: 'prospecting', help: 'A closed stage also closes the deal.' },
    {
      name: 'probability', label: 'Probability, %', type: 'number', step: '1',
      visible: (values) => !String(values.stage).startsWith('closed_'), help: 'Left empty in a new deal, it follows from the stage.',
    },
    { name: 'lost_reason', label: 'Reason of the loss', type: 'textarea', visible: (values) => values.stage === 'closed_lost' },
    { name: 'expected_close_date', label: 'Expected close date', type: 'date' },
    { name: 'owner_id', label: 'Owner', type: 'reference', reference: colleague('owner.name'), help: 'You, when left empty in a new deal.' },
    { name: 'description', label: 'Description', type: 'textarea' },
  ],
};

const leadsApi = resourceApi('/leads', 'leads');

export const CustomersPage = () => <ResourcePage config={customers} />;
export const LeadsPage = () => <ResourcePage config={leads} />;
export const DealsPage = () => <ResourcePage config={deals} />;
