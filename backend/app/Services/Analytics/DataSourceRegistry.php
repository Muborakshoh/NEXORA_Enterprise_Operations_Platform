<?php

namespace App\Services\Analytics;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Whitelist of the tables and columns analytics is allowed to read.
 *
 * Nothing that reaches SQL (table, column, function) ever comes from the client:
 * the client only picks keys that exist in this registry.
 *
 * Field roles: dimension (group/filter), measure (aggregate), time (time axis), attribute (filter only).
 */
final class DataSourceRegistry
{
    private const SOURCES = [
        'transactions' => [
            'name' => 'Transactions',
            'description' => 'Completed income and expense transactions. Reversed entries are excluded; money is always grouped by currency.',
            'permission' => Permission::FinanceView,
            'table' => 'transactions',
            'org_column' => 'organization_id',
            'soft_deletes' => true,
            'base_conditions' => ['status' => 'completed'],
            'time_column' => 'date',
            'currency_column' => 'currency',
            'fields' => [
                'id' => ['type' => 'uuid', 'role' => 'attribute'],
                'account_id' => ['type' => 'uuid', 'role' => 'dimension'],
                'category_id' => ['type' => 'uuid', 'role' => 'dimension', 'nullable' => true],
                'type' => ['type' => 'string', 'role' => 'dimension', 'description' => 'Dimension: income or expense'],
                'currency' => ['type' => 'string', 'role' => 'dimension'],
                'amount' => ['type' => 'number', 'role' => 'measure', 'money' => true],
                'description' => ['type' => 'string', 'role' => 'attribute', 'searchable' => true],
                'reference' => ['type' => 'string', 'role' => 'attribute', 'nullable' => true, 'searchable' => true],
                'date' => ['type' => 'date', 'role' => 'time'],
                'created_at' => ['type' => 'datetime', 'role' => 'attribute'],
            ],
        ],
        'customers' => [
            'name' => 'Customers',
            'description' => 'Customers of the organization.',
            'permission' => Permission::CrmView,
            'table' => 'customers',
            'org_column' => 'organization_id',
            'soft_deletes' => true,
            'base_conditions' => [],
            'time_column' => 'created_at',
            'currency_column' => null,
            'fields' => [
                'id' => ['type' => 'uuid', 'role' => 'attribute'],
                'name' => ['type' => 'string', 'role' => 'attribute', 'searchable' => true],
                'email' => ['type' => 'string', 'role' => 'attribute', 'searchable' => true],
                'company' => ['type' => 'string', 'role' => 'dimension', 'nullable' => true, 'searchable' => true],
                'status' => ['type' => 'string', 'role' => 'dimension'],
                'assigned_to' => ['type' => 'uuid', 'role' => 'dimension', 'nullable' => true],
                'created_at' => ['type' => 'datetime', 'role' => 'time'],
            ],
        ],
        'leads' => [
            'name' => 'Leads',
            'description' => 'Potential customers and where they came from.',
            'permission' => Permission::CrmView,
            'table' => 'leads',
            'org_column' => 'organization_id',
            'soft_deletes' => true,
            'base_conditions' => [],
            'time_column' => 'created_at',
            'currency_column' => 'currency',
            'fields' => [
                'id' => ['type' => 'uuid', 'role' => 'attribute'],
                'title' => ['type' => 'string', 'role' => 'attribute', 'searchable' => true],
                'source' => ['type' => 'string', 'role' => 'dimension'],
                'status' => ['type' => 'string', 'role' => 'dimension'],
                'priority' => ['type' => 'string', 'role' => 'dimension'],
                'value' => ['type' => 'number', 'role' => 'measure', 'nullable' => true, 'money' => true],
                'currency' => ['type' => 'string', 'role' => 'dimension'],
                'assigned_to' => ['type' => 'uuid', 'role' => 'dimension', 'nullable' => true],
                'expected_close_date' => ['type' => 'date', 'role' => 'attribute', 'nullable' => true],
                'created_at' => ['type' => 'datetime', 'role' => 'time'],
            ],
        ],
        'deals' => [
            'name' => 'Deals',
            'description' => 'Deals and their outcome; money is always grouped by currency.',
            'permission' => Permission::CrmView,
            'table' => 'deals',
            'org_column' => 'organization_id',
            'soft_deletes' => true,
            'base_conditions' => [],
            'time_column' => 'created_at',
            'currency_column' => 'currency',
            'fields' => [
                'id' => ['type' => 'uuid', 'role' => 'attribute'],
                'title' => ['type' => 'string', 'role' => 'attribute', 'searchable' => true],
                'stage' => ['type' => 'string', 'role' => 'dimension'],
                'status' => ['type' => 'string', 'role' => 'dimension'],
                'customer_id' => ['type' => 'uuid', 'role' => 'dimension'],
                'owner_id' => ['type' => 'uuid', 'role' => 'dimension'],
                'amount' => ['type' => 'number', 'role' => 'measure', 'money' => true],
                'currency' => ['type' => 'string', 'role' => 'dimension'],
                'probability' => ['type' => 'number', 'role' => 'measure'],
                'expected_close_date' => ['type' => 'date', 'role' => 'attribute', 'nullable' => true],
                'actual_close_date' => ['type' => 'date', 'role' => 'attribute', 'nullable' => true],
                'created_at' => ['type' => 'datetime', 'role' => 'time'],
            ],
        ],
        'invoices' => [
            'name' => 'Invoices',
            'description' => 'Invoices by issue date; money is always grouped by currency.',
            'permission' => Permission::FinanceView,
            'table' => 'invoices',
            'org_column' => 'organization_id',
            'soft_deletes' => true,
            'base_conditions' => [],
            'time_column' => 'issue_date',
            'currency_column' => 'currency',
            'fields' => [
                'id' => ['type' => 'uuid', 'role' => 'attribute'],
                'invoice_number' => ['type' => 'string', 'role' => 'attribute', 'searchable' => true],
                'status' => ['type' => 'string', 'role' => 'dimension'],
                'customer_id' => ['type' => 'uuid', 'role' => 'dimension'],
                'subtotal' => ['type' => 'number', 'role' => 'measure', 'money' => true],
                'tax_amount' => ['type' => 'number', 'role' => 'measure', 'money' => true],
                'discount_amount' => ['type' => 'number', 'role' => 'measure', 'money' => true],
                'total' => ['type' => 'number', 'role' => 'measure', 'money' => true],
                'currency' => ['type' => 'string', 'role' => 'dimension'],
                'issue_date' => ['type' => 'date', 'role' => 'time'],
                'due_date' => ['type' => 'date', 'role' => 'attribute'],
                'paid_date' => ['type' => 'date', 'role' => 'attribute', 'nullable' => true],
            ],
        ],
        'payments' => [
            'name' => 'Payments',
            'description' => 'Received payments. Refunded ones are excluded.',
            'permission' => Permission::FinanceView,
            'table' => 'payments',
            'org_column' => 'organization_id',
            'soft_deletes' => true,
            'base_conditions' => ['status' => 'completed'],
            'time_column' => 'paid_at',
            'currency_column' => 'currency',
            'fields' => [
                'id' => ['type' => 'uuid', 'role' => 'attribute'],
                'invoice_id' => ['type' => 'uuid', 'role' => 'dimension', 'nullable' => true],
                'customer_id' => ['type' => 'uuid', 'role' => 'dimension', 'nullable' => true],
                'method' => ['type' => 'string', 'role' => 'dimension'],
                'amount' => ['type' => 'number', 'role' => 'measure', 'money' => true],
                'currency' => ['type' => 'string', 'role' => 'dimension'],
                'reference' => ['type' => 'string', 'role' => 'attribute', 'nullable' => true, 'searchable' => true],
                'paid_at' => ['type' => 'datetime', 'role' => 'time'],
            ],
        ],
        'products' => [
            'name' => 'Products',
            'description' => 'The product catalogue.',
            'permission' => Permission::InventoryView,
            'table' => 'products',
            'org_column' => 'organization_id',
            'soft_deletes' => true,
            'base_conditions' => [],
            'time_column' => 'created_at',
            'currency_column' => null,
            'fields' => [
                'id' => ['type' => 'uuid', 'role' => 'attribute'],
                'sku' => ['type' => 'string', 'role' => 'attribute', 'searchable' => true],
                'name' => ['type' => 'string', 'role' => 'attribute', 'searchable' => true],
                'category_id' => ['type' => 'uuid', 'role' => 'dimension', 'nullable' => true],
                'unit' => ['type' => 'string', 'role' => 'dimension'],
                'cost_price' => ['type' => 'number', 'role' => 'measure'],
                'selling_price' => ['type' => 'number', 'role' => 'measure'],
                'is_active' => ['type' => 'boolean', 'role' => 'dimension'],
                'created_at' => ['type' => 'datetime', 'role' => 'time'],
            ],
        ],
        'stock_movements' => [
            'name' => 'Stock movements',
            'description' => 'Goods that came in, went out or were corrected.',
            'permission' => Permission::InventoryView,
            'table' => 'stock_movements',
            'org_column' => 'organization_id',
            'soft_deletes' => false,
            'base_conditions' => [],
            'time_column' => 'created_at',
            'currency_column' => null,
            'fields' => [
                'id' => ['type' => 'uuid', 'role' => 'attribute'],
                'product_id' => ['type' => 'uuid', 'role' => 'dimension'],
                'warehouse_id' => ['type' => 'uuid', 'role' => 'dimension'],
                'type' => ['type' => 'string', 'role' => 'dimension'],
                'quantity' => ['type' => 'number', 'role' => 'measure'],
                'notes' => ['type' => 'string', 'role' => 'attribute', 'nullable' => true, 'searchable' => true],
                'created_at' => ['type' => 'datetime', 'role' => 'time'],
            ],
        ],
        'servers' => [
            'name' => 'Servers',
            'description' => 'Registered servers.',
            'permission' => Permission::InfrastructureView,
            'table' => 'servers',
            'org_column' => 'organization_id',
            'soft_deletes' => true,
            'base_conditions' => [],
            'time_column' => 'created_at',
            'currency_column' => null,
            'fields' => [
                'id' => ['type' => 'uuid', 'role' => 'attribute'],
                'name' => ['type' => 'string', 'role' => 'attribute', 'searchable' => true],
                'hostname' => ['type' => 'string', 'role' => 'attribute', 'searchable' => true],
                'ip_address' => ['type' => 'string', 'role' => 'attribute'],
                'os' => ['type' => 'string', 'role' => 'dimension'],
                'status' => ['type' => 'string', 'role' => 'dimension'],
                'provider' => ['type' => 'string', 'role' => 'dimension'],
                'region' => ['type' => 'string', 'role' => 'dimension', 'nullable' => true],
                'created_at' => ['type' => 'datetime', 'role' => 'time'],
            ],
        ],
        'infrastructure_alerts' => [
            'name' => 'Infrastructure alerts',
            'description' => 'Problems reported for servers and services.',
            'permission' => Permission::InfrastructureView,
            'table' => 'infrastructure_alerts',
            'org_column' => 'organization_id',
            'soft_deletes' => false,
            'base_conditions' => [],
            'time_column' => 'created_at',
            'currency_column' => null,
            'fields' => [
                'id' => ['type' => 'uuid', 'role' => 'attribute'],
                'type' => ['type' => 'string', 'role' => 'dimension'],
                'severity' => ['type' => 'string', 'role' => 'dimension'],
                'status' => ['type' => 'string', 'role' => 'dimension'],
                'resource_type' => ['type' => 'string', 'role' => 'dimension'],
                'resource_name' => ['type' => 'string', 'role' => 'dimension', 'nullable' => true, 'searchable' => true],
                'title' => ['type' => 'string', 'role' => 'attribute', 'searchable' => true],
                'created_at' => ['type' => 'datetime', 'role' => 'time'],
            ],
        ],
        'security_events' => [
            'name' => 'Security events',
            'description' => 'Security events of the organization.',
            'permission' => Permission::SecurityView,
            'table' => 'security_events',
            'org_column' => 'organization_id',
            'soft_deletes' => false,
            'base_conditions' => [],
            'time_column' => 'created_at',
            'currency_column' => null,
            'fields' => [
                'id' => ['type' => 'uuid', 'role' => 'attribute'],
                'type' => ['type' => 'string', 'role' => 'dimension'],
                'severity' => ['type' => 'string', 'role' => 'dimension'],
                'source' => ['type' => 'string', 'role' => 'dimension'],
                'status' => ['type' => 'string', 'role' => 'dimension'],
                'acknowledged' => ['type' => 'boolean', 'role' => 'dimension'],
                'user_id' => ['type' => 'uuid', 'role' => 'dimension', 'nullable' => true],
                'ip_address' => ['type' => 'string', 'role' => 'dimension'],
                'title' => ['type' => 'string', 'role' => 'attribute', 'searchable' => true],
                'created_at' => ['type' => 'datetime', 'role' => 'time'],
            ],
        ],
        'audit_logs' => [
            'name' => 'Audit logs',
            'description' => 'Audit trail of sensitive operations.',
            'permission' => Permission::AuditView,
            'table' => 'audit_logs',
            'org_column' => 'organization_id',
            'soft_deletes' => false,
            'base_conditions' => [],
            'time_column' => 'created_at',
            'currency_column' => null,
            'fields' => [
                'id' => ['type' => 'uuid', 'role' => 'attribute'],
                'action' => ['type' => 'string', 'role' => 'dimension'],
                'resource_type' => ['type' => 'string', 'role' => 'dimension'],
                'resource_name' => ['type' => 'string', 'role' => 'attribute', 'nullable' => true, 'searchable' => true],
                'user_id' => ['type' => 'uuid', 'role' => 'dimension'],
                'ip_address' => ['type' => 'string', 'role' => 'dimension'],
                'created_at' => ['type' => 'datetime', 'role' => 'time'],
            ],
        ],
        'suspicious_activities' => [
            'name' => 'Suspicious activities',
            'description' => 'Potentially suspicious activity detected by the security module.',
            'permission' => Permission::SecurityView,
            'table' => 'suspicious_activities',
            'org_column' => 'organization_id',
            'soft_deletes' => false,
            'base_conditions' => [],
            'time_column' => 'created_at',
            'currency_column' => null,
            'fields' => [
                'id' => ['type' => 'uuid', 'role' => 'attribute'],
                'type' => ['type' => 'string', 'role' => 'dimension'],
                'status' => ['type' => 'string', 'role' => 'dimension'],
                'confidence' => ['type' => 'number', 'role' => 'measure', 'description' => 'Measure: detection confidence, 0-100'],
                'user_id' => ['type' => 'uuid', 'role' => 'dimension', 'nullable' => true],
                'ip_address' => ['type' => 'string', 'role' => 'dimension'],
                'title' => ['type' => 'string', 'role' => 'attribute', 'searchable' => true],
                'created_at' => ['type' => 'datetime', 'role' => 'time'],
            ],
        ],
    ];

    /** @return list<string> */
    public function ids(): array
    {
        return array_keys(self::SOURCES);
    }

    /**
     * Sources the user may read: analytics must not reveal what the module itself hides.
     *
     * @return list<string>
     */
    public function idsFor(User $user): array
    {
        return array_values(array_filter(
            $this->ids(),
            fn (string $id) => $user->can(self::SOURCES[$id]['permission']->value),
        ));
    }

    /**
     * Sources the user may not read, to leave them out of lists.
     *
     * @return list<string>
     */
    public function hiddenFrom(User $user): array
    {
        return array_values(array_diff($this->ids(), $this->idsFor($user)));
    }

    public function has(string $id): bool
    {
        return isset(self::SOURCES[$id]);
    }

    public function get(string $id): array
    {
        if (! $this->has($id)) {
            throw ValidationException::withMessages(['data_source' => ['Unknown data source.']]);
        }

        return self::SOURCES[$id];
    }

    /** Public description in the shape the frontend expects (DataSource). */
    public function describe(string $id): array
    {
        $source = $this->get($id);

        $fields = [];
        foreach ($source['fields'] as $name => $field) {
            $fields[] = [
                'name' => $name,
                'role' => $field['role'],
                // An id of another record, which says nothing to a reader.
                'is_reference' => $field['type'] === 'uuid',
                'type' => $field['type'] === 'uuid' ? 'string' : $field['type'],
                'description' => $field['description']
                    ?? (ucfirst($field['role']) . (! empty($field['money']) ? ' (money)' : '')),
                'nullable' => $field['nullable'] ?? false,
            ];
        }

        return [
            'id' => $id,
            'name' => $source['name'],
            'type' => 'database',
            'description' => $source['description'],
            'schema' => ['fields' => $fields, 'primary_key' => 'id'],
            'created_at' => date('c', (int) filemtime(__FILE__)),
        ];
    }
}
