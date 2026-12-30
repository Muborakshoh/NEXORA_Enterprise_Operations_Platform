import type { Permission } from '../../core/types/auth';

interface NavigationLink {
  path: string;
  label: string;
  /** Needed to see the page; without it, everybody may. */
  permission?: Permission;
}

/** The sidebar, which is also the source of the page titles. */
export const NAVIGATION: { title?: string; links: NavigationLink[] }[] = [
  { links: [{ path: '/', label: 'Dashboard' }] },
  {
    title: 'CRM',
    links: [
      { path: '/crm/customers', label: 'Customers', permission: 'crm.view' },
      { path: '/crm/leads', label: 'Leads', permission: 'crm.view' },
      { path: '/crm/deals', label: 'Deals', permission: 'crm.view' },
    ],
  },
  {
    title: 'Finance',
    links: [
      { path: '/finance/invoices', label: 'Invoices', permission: 'finance.view' },
      { path: '/finance/payments', label: 'Payments', permission: 'finance.view' },
      { path: '/finance/transactions', label: 'Transactions', permission: 'finance.view' },
      { path: '/finance/accounts', label: 'Accounts', permission: 'finance.view' },
      { path: '/finance/categories', label: 'Transaction Categories', permission: 'finance.view' },
    ],
  },
  {
    title: 'Inventory',
    links: [
      { path: '/inventory/products', label: 'Products', permission: 'inventory.view' },
      { path: '/inventory/stock', label: 'Stock', permission: 'inventory.view' },
      { path: '/inventory/movements', label: 'Movements', permission: 'inventory.view' },
      { path: '/inventory/warehouses', label: 'Warehouses', permission: 'inventory.view' },
      { path: '/inventory/suppliers', label: 'Suppliers', permission: 'inventory.view' },
      { path: '/inventory/categories', label: 'Product Categories', permission: 'inventory.view' },
    ],
  },
  {
    title: 'Infrastructure',
    links: [
      { path: '/infrastructure/servers', label: 'Servers', permission: 'infrastructure.view' },
      { path: '/infrastructure/services', label: 'Services', permission: 'infrastructure.view' },
      { path: '/infrastructure/alerts', label: 'Alerts', permission: 'infrastructure.view' },
    ],
  },
  {
    title: 'Analytics',
    links: [
      { path: '/analytics/dashboards', label: 'Dashboards', permission: 'analytics.view' },
      { path: '/analytics/reports', label: 'Reports', permission: 'analytics.view' },
      { path: '/analytics/exports', label: 'Exports', permission: 'analytics.view' },
      { path: '/analytics/aggregations', label: 'Aggregations', permission: 'analytics.view' },
    ],
  },
  {
    title: 'AI',
    links: [
      { path: '/ai/assistant', label: 'AI Assistant', permission: 'ai.use' },
      { path: '/ai/assistants', label: 'Assistants', permission: 'ai.view' },
      { path: '/ai/tools', label: 'Tools', permission: 'ai.view' },
      { path: '/ai/analytics', label: 'AI Analytics', permission: 'ai.view' },
      { path: '/ai/anomaly-detection', label: 'Anomaly Detection', permission: 'ai.view' },
      { path: '/ai/recommendations', label: 'Recommendations', permission: 'ai.view' },
    ],
  },
  {
    title: 'Security',
    links: [
      { path: '/security/events', label: 'Security Events', permission: 'security.view' },
      { path: '/security/audit', label: 'Audit Log', permission: 'audit.view' },
      { path: '/security/sessions', label: 'Sessions' },
      { path: '/security/suspicious', label: 'Suspicious Activity', permission: 'security.view' },
    ],
  },
  {
    title: 'Organization',
    links: [
      { path: '/admin/members', label: 'Members', permission: 'members.view' },
      { path: '/admin/invitations', label: 'Invitations', permission: 'members.manage' },
    ],
  },
];

export function getPageTitle(pathname: string): string {
  if (pathname === '/profile') return 'Profile';
  if (pathname.startsWith('/analytics/dashboards/')) return 'Dashboard';
  return NAVIGATION.flatMap(({ links }) => links).find(({ path }) => path === pathname)?.label ?? 'NEXORA';
}
