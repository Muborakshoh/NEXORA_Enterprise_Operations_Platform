/** Records of CRM, finance, inventory, infrastructure and members, as the API returns them. Money is an exact string. */

import type { Role } from './auth';

interface Named {
  id: string;
  name: string;
}

export interface Customer {
  id: string;
  name: string;
  email: string;
  phone: string | null;
  company: string | null;
  position: string | null;
  status: 'active' | 'inactive' | 'prospect' | 'churned';
  assigned_to: string | null;
  assigned_user: Named | null;
  created_at: string;
  /** Only in the answer for a single customer. */
  leads_count?: number;
  deals_count?: number;
  invoices_count?: number;
}

export interface Lead {
  id: string;
  title: string;
  source: string;
  status: 'new' | 'contacted' | 'qualified' | 'unqualified' | 'converted';
  priority: 'low' | 'medium' | 'high' | 'urgent';
  value: string | null;
  currency: string;
  contact_name: string;
  contact_email: string;
  company: string | null;
  assigned_user: Named | null;
  expected_close_date: string | null;
}

export interface Deal {
  id: string;
  title: string;
  amount: string;
  currency: string;
  probability: number;
  stage: string;
  status: 'open' | 'won' | 'lost';
  customer: Named | null;
  owner: Named | null;
  expected_close_date: string | null;
}

export interface Account {
  id: string;
  name: string;
  type: string;
  currency: string;
  balance: string;
  is_default: boolean;
  is_active: boolean;
}

export interface TransactionCategory {
  id: string;
  name: string;
  type: 'income' | 'expense';
  color: string | null;
}

export interface Transaction {
  id: string;
  type: 'income' | 'expense';
  status: 'completed' | 'reversed' | 'reversal';
  amount: string;
  currency: string;
  description: string;
  reference: string | null;
  date: string;
  account: Named | null;
  category: Named | null;
}

export interface TransactionSummary {
  currency: string;
  total_income: string;
  total_expense: string;
  net_amount: string;
}

export interface Payment {
  id: string;
  amount: string;
  currency: string;
  method: string;
  status: 'completed' | 'refunded';
  reference: string | null;
  paid_at: string;
  invoice: { id: string; invoice_number: string } | null;
  customer: Named | null;
}

export interface Invoice {
  id: string;
  invoice_number: string;
  status: 'draft' | 'sent' | 'partially_paid' | 'paid' | 'cancelled';
  is_overdue: boolean;
  currency: string;
  subtotal: string;
  tax_rate: string;
  tax_amount: string;
  discount_rate: string;
  discount_amount: string;
  total: string;
  paid_amount: string;
  issue_date: string;
  due_date: string;
  notes: string | null;
  terms: string | null;
  items: { description: string; quantity: string | number; unit_price: string | number; total: string }[];
  customer: Named | null;
  payments?: Payment[];
}

export interface ProductCategory {
  id: string;
  name: string;
  description: string | null;
}

export interface Product {
  id: string;
  sku: string;
  name: string;
  unit: string;
  cost_price: string;
  selling_price: string;
  barcode: string | null;
  description: string | null;
  is_active: boolean;
  category: Named | null;
  stock_quantity: string | null;
  stock?: Stock[];
}

export interface Warehouse {
  id: string;
  name: string;
  code: string;
  is_active: boolean;
  manager: Named | null;
  address: Record<string, string | null> | null;
}

export interface Supplier {
  id: string;
  name: string;
  contact_name: string | null;
  email: string;
  phone: string | null;
  website: string | null;
  payment_terms: string | null;
  is_active: boolean;
}

export interface Stock {
  id: string;
  quantity: string;
  reserved_quantity: string;
  available_quantity: string;
  reorder_point: string;
  max_stock_level: string;
  product?: (Named & { sku: string; unit: string }) | null;
  warehouse: Named | null;
}

export interface StockMovement {
  id: string;
  type: string;
  quantity: string;
  notes: string | null;
  created_at: string;
  product: (Named & { sku: string; unit: string }) | null;
  warehouse: Named | null;
  performed_by_user: Named | null;
}

export interface Server {
  id: string;
  name: string;
  hostname: string;
  ip_address: string;
  os: string;
  os_version: string;
  status: 'online' | 'offline' | 'warning' | 'maintenance';
  provider: string;
  region: string | null;
  specs: { cpu_cores?: number; ram_gb?: number; disk_gb?: number } | null;
  services_count: number;
  services?: Service[];
}

export interface Service {
  id: string;
  name: string;
  type: string;
  status: 'running' | 'stopped' | 'error' | 'unknown';
  port: number | null;
  version: string | null;
  health_check_url: string | null;
  server: Named | null;
}

export interface InfrastructureAlert {
  id: string;
  title: string;
  description: string;
  severity: 'info' | 'warning' | 'critical';
  status: 'active' | 'acknowledged' | 'resolved';
  resource_type: string;
  resource_name: string | null;
  created_at: string;
}

export interface Member {
  id: string;
  name: string;
  email: string;
  role: Role;
  last_login_at: string | null;
  joined_at: string;
}

export interface Invitation {
  id: string;
  email: string;
  role: Role;
  expires_at: string;
  inviter: Named | null;
  /** Only in the answer that creates the invitation. */
  token?: string;
}

export interface MoneyAmount {
  currency: string;
  amount: string;
}

/** GET /overview. A module is missing when the user may not see it. */
export interface Overview {
  modules: {
    crm?: { customers: number; open_leads: number; open_deals: number; pipeline: MoneyAmount[] };
    finance?: {
      balances: MoneyAmount[];
      income_this_month: MoneyAmount[];
      expenses_this_month: MoneyAmount[];
      overdue_invoices: number;
      overdue_amount: MoneyAmount[];
    };
    inventory?: { products: number; low_stock: number };
    infrastructure?: { servers: number; servers_with_problems: number; open_alerts: number };
    security?: { active_events: number; suspicious_activities: number };
  };
  /** Null when the user may not read the audit log. */
  recent_activity: {
    id: string;
    action: string;
    resource_type: string;
    resource_name: string | null;
    user_name: string | null;
    created_at: string;
  }[] | null;
}
