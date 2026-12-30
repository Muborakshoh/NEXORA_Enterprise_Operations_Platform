/** Inventory: products, stock, movements, warehouses and suppliers. */

import { ResourcePage, options, type ResourceConfig } from '../../shared/components/records';
import { ActiveStatus, byName, colleague, Facts, isActiveField, isActiveFilter, Primary, product, warehouse } from '../../shared/components/records/common';
import { Badge } from '../../shared/components/ui';
import { formatDateTime, formatNumber, humanize } from '../../shared/format';
import type { Product, ProductCategory, Stock, StockMovement, Supplier, Warehouse } from '../../core/types/business';

const products: ResourceConfig<Product> = {
  path: '/products',
  listKey: 'products',
  title: 'Products',
  singular: 'Product',
  description: 'What you keep in stock and sell',
  manage: 'inventory.manage',
  filters: [isActiveFilter],
  columns: [
    { header: 'Product', render: (row) => <Primary note={row.sku}>{row.name}</Primary> },
    { header: 'Category', render: (row) => row.category?.name ?? '—' },
    { header: 'Status', render: (row) => <ActiveStatus isActive={row.is_active} /> },
    { header: 'Cost', isNumber: true, render: (row) => formatNumber(row.cost_price) },
    { header: 'Price', isNumber: true, render: (row) => formatNumber(row.selling_price) },
    { header: 'In stock', isNumber: true, render: (row) => `${formatNumber(row.stock_quantity ?? 0)} ${row.unit}` },
  ],
  fields: [
    { name: 'sku', label: 'SKU', required: true, createOnly: true, help: 'Cannot be changed later.' },
    { name: 'name', label: 'Name', required: true },
    { name: 'category_id', label: 'Category', type: 'reference', reference: byName('/product-categories', 'categories', 'category.name') },
    { name: 'unit', label: 'Unit', required: true, initial: 'pcs' },
    { name: 'cost_price', label: 'Cost price', type: 'number', step: '0.01', required: true },
    { name: 'selling_price', label: 'Selling price', type: 'number', step: '0.01', required: true },
    { name: 'barcode', label: 'Barcode' },
    { name: 'description', label: 'Description', type: 'textarea' },
    isActiveField,
  ],
  details: (row) => (
    <div className="space-y-6">
      <Facts rows={[
        ['SKU', row.sku], ['Name', row.name], ['Category', row.category?.name], ['Barcode', row.barcode], ['Description', row.description],
        ['In stock', `${formatNumber(row.stock_quantity ?? 0)} ${row.unit}`],
      ]} />
      {!!row.stock?.length && (
        <Facts rows={row.stock.map((stock) => [stock.warehouse?.name ?? '—', `${formatNumber(stock.quantity)} ${row.unit}`])} />
      )}
    </div>
  ),
};

const categories: ResourceConfig<ProductCategory> = {
  path: '/product-categories',
  listKey: 'categories',
  title: 'Categories',
  singular: 'Category',
  description: 'Groups of products',
  manage: 'inventory.manage',
  columns: [
    { header: 'Name', render: (row) => <Primary>{row.name}</Primary> },
    { header: 'Description', render: (row) => row.description ?? '—' },
  ],
  fields: [
    { name: 'name', label: 'Name', required: true },
    { name: 'description', label: 'Description', type: 'textarea' },
  ],
};

const isLow = (row: Stock) => Number(row.reorder_point) > 0 && Number(row.available_quantity) <= Number(row.reorder_point);

const stock: ResourceConfig<Stock> = {
  path: '/stock',
  listKey: 'stock',
  title: 'Stock',
  singular: 'Stock level',
  description: 'Quantities per warehouse; they change only through movements',
  manage: 'inventory.manage',
  filters: [{ name: 'low', label: 'Level', options: [{ value: 'true', label: 'Low stock' }] }],
  columns: [
    { header: 'Product', render: (row) => <Primary note={row.product?.sku}>{row.product?.name ?? '—'}</Primary> },
    { header: 'Warehouse', render: (row) => row.warehouse?.name ?? '—' },
    { header: 'Level', render: (row) => (isLow(row) ? <Badge variant="warning">Low</Badge> : <Badge variant="success">Enough</Badge>) },
    { header: 'Reorder at', isNumber: true, render: (row) => formatNumber(row.reorder_point) },
    { header: 'Quantity', isNumber: true, render: (row) => `${formatNumber(row.quantity)} ${row.product?.unit ?? ''}` },
  ],
  canCreate: false,
  remove: false,
  fields: [
    { name: 'reorder_point', label: 'Reorder at', type: 'number', step: '0.01', required: true, help: 'At this quantity the stock is reported as low.' },
    { name: 'max_stock_level', label: 'Maximum level', type: 'number', step: '0.01', required: true },
  ],
};

const MOVEMENTS = options('purchase', 'return', 'sale', 'damage', 'loss', 'adjustment');

const movements: ResourceConfig<StockMovement> = {
  path: '/stock-movements',
  listKey: 'movements',
  title: 'Movements',
  singular: 'Movement',
  description: 'Every change of the stock',
  manage: 'inventory.manage',
  filters: [{ name: 'type', label: 'Type', options: [...MOVEMENTS, ...options('transfer_in', 'transfer_out')] }],
  columns: [
    { header: 'Time', render: (row) => formatDateTime(row.created_at) },
    { header: 'Product', render: (row) => <Primary note={row.product?.sku}>{row.product?.name ?? '—'}</Primary> },
    { header: 'Warehouse', render: (row) => row.warehouse?.name ?? '—' },
    { header: 'Type', render: (row) => <Primary note={row.notes}>{humanize(row.type)}</Primary> },
    { header: 'By', render: (row) => row.performed_by_user?.name ?? '—' },
    { header: 'Quantity', isNumber: true, render: (row) => `${formatNumber(row.quantity)} ${row.product?.unit ?? ''}` },
  ],
  canEdit: false,
  remove: false,
  fields: [
    { name: 'type', label: 'Type', type: 'select', options: MOVEMENTS, required: true, initial: 'purchase', help: 'Purchase and return add goods; sale, damage and loss take them away.' },
    { name: 'product_id', label: 'Product', type: 'reference', reference: product, required: true },
    { name: 'warehouse_id', label: 'Warehouse', type: 'reference', reference: warehouse, required: true },
    { name: 'quantity', label: 'Quantity', type: 'number', step: '0.01', required: true, help: 'An adjustment may be negative and needs a note.' },
    { name: 'notes', label: 'Notes', type: 'textarea' },
  ],
  pageActions: [{
    label: 'Transfer',
    path: '/stock-transfers',
    fields: [
      { name: 'product_id', label: 'Product', type: 'reference', reference: product, required: true },
      { name: 'from_warehouse_id', label: 'From', type: 'reference', reference: warehouse, required: true },
      { name: 'to_warehouse_id', label: 'To', type: 'reference', reference: warehouse, required: true },
      { name: 'quantity', label: 'Quantity', type: 'number', step: '0.01', required: true },
      { name: 'notes', label: 'Notes', type: 'textarea' },
    ],
  }],
};

const warehouses: ResourceConfig<Warehouse> = {
  path: '/warehouses',
  listKey: 'warehouses',
  title: 'Warehouses',
  singular: 'Warehouse',
  description: 'Places where goods are kept',
  manage: 'inventory.manage',
  filters: [isActiveFilter],
  columns: [
    { header: 'Name', render: (row) => <Primary note={row.code}>{row.name}</Primary> },
    { header: 'Address', render: (row) => [row.address?.street, row.address?.city, row.address?.country].filter(Boolean).join(', ') || '—' },
    { header: 'Manager', render: (row) => row.manager?.name ?? '—' },
    { header: 'Status', render: (row) => <ActiveStatus isActive={row.is_active} /> },
  ],
  fields: [
    { name: 'name', label: 'Name', required: true },
    { name: 'code', label: 'Code', required: true },
    { name: 'address.street', label: 'Street' },
    { name: 'address.city', label: 'City' },
    { name: 'address.country', label: 'Country' },
    { name: 'manager_id', label: 'Manager', type: 'reference', reference: colleague('manager.name') },
    isActiveField,
  ],
};

const suppliers: ResourceConfig<Supplier> = {
  path: '/suppliers',
  listKey: 'suppliers',
  title: 'Suppliers',
  singular: 'Supplier',
  description: 'Companies you buy from',
  manage: 'inventory.manage',
  filters: [isActiveFilter],
  columns: [
    { header: 'Name', render: (row) => <Primary note={row.contact_name}>{row.name}</Primary> },
    { header: 'Contact', render: (row) => <Primary note={row.phone}>{row.email}</Primary> },
    {
      header: 'Website',
      render: (row) => (row.website
        ? <a href={row.website} target="_blank" rel="noopener noreferrer" className="text-accent-500 hover:underline">{new URL(row.website).hostname}</a>
        : '—'),
    },
    { header: 'Payment terms', render: (row) => row.payment_terms ?? '—' },
    { header: 'Status', render: (row) => <ActiveStatus isActive={row.is_active} /> },
  ],
  fields: [
    { name: 'name', label: 'Name', required: true },
    { name: 'contact_name', label: 'Contact person' },
    { name: 'email', label: 'Email', type: 'email', required: true },
    { name: 'phone', label: 'Phone' },
    { name: 'website', label: 'Website', type: 'url', placeholder: 'https://' },
    { name: 'tax_id', label: 'Tax ID' },
    { name: 'payment_terms', label: 'Payment terms' },
    { name: 'notes', label: 'Notes', type: 'textarea' },
    isActiveField,
  ],
};

export const ProductsPage = () => <ResourcePage config={products} />;
export const ProductCategoriesPage = () => <ResourcePage config={categories} />;
export const StockPage = () => <ResourcePage config={stock} />;
export const MovementsPage = () => <ResourcePage config={movements} />;
export const WarehousesPage = () => <ResourcePage config={warehouses} />;
export const SuppliersPage = () => <ResourcePage config={suppliers} />;
