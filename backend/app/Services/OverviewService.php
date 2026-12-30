<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\InfrastructureAlert;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Product;
use App\Models\SecurityEvent;
use App\Models\Server;
use App\Models\Stock;
use App\Models\SuspiciousActivity;
use App\Models\Transaction;
use App\Models\User;

/** The current state of the organization, limited to the modules that the user may see. */
class OverviewService
{
    private const MODULES = ['crm', 'finance', 'inventory', 'infrastructure', 'security'];

    /** @return array<string, array> module => figures */
    public function figures(User $user): array
    {
        $figures = [];
        foreach (self::MODULES as $module) {
            if ($user->can("$module.view")) {
                $figures[$module] = $this->{$module}($user->organization_id);
            }
        }

        return $figures;
    }

    /** The latest changes, for those who may read the audit log. */
    public function recentActivity(User $user): ?array
    {
        if (! $user->can('audit.view')) {
            return null;
        }

        return AuditLog::where('organization_id', $user->organization_id)
            ->with('user:id,name')
            ->latest()
            ->orderBy('id')
            ->limit(10)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'resource_type' => $log->resource_type,
                'resource_name' => $log->resource_name,
                'user_name' => $log->user?->name,
                'created_at' => $log->created_at,
            ])
            ->all();
    }

    private function crm(string $org): array
    {
        return [
            'customers' => Customer::where('organization_id', $org)->count(),
            'open_leads' => Lead::where('organization_id', $org)->whereIn('status', ['new', 'contacted', 'qualified'])->count(),
            'open_deals' => Deal::where('organization_id', $org)->where('status', 'open')->count(),
            'pipeline' => $this->perCurrency(Deal::where('organization_id', $org)->where('status', 'open'), 'sum(amount)'),
        ];
    }

    private function finance(string $org): array
    {
        $month = Transaction::where('organization_id', $org)
            ->where('status', 'completed')
            ->where('date', '>=', now()->startOfMonth()->toDateString())
            ->where('date', '<=', now()->toDateString());
        $overdue = Invoice::where('organization_id', $org)->overdue();

        return [
            'balances' => $this->perCurrency(Account::where('organization_id', $org)->where('is_active', true), 'sum(balance)'),
            'income_this_month' => $this->perCurrency((clone $month)->where('type', 'income'), 'sum(amount)'),
            'expenses_this_month' => $this->perCurrency((clone $month)->where('type', 'expense'), 'sum(amount)'),
            'overdue_invoices' => (clone $overdue)->count(),
            'overdue_amount' => $this->perCurrency($overdue, "sum(total - coalesce((select sum(p.amount) from payments p
                where p.invoice_id = invoices.id and p.status = 'completed' and p.deleted_at is null), 0))"),
        ];
    }

    private function inventory(string $org): array
    {
        return [
            'products' => Product::where('organization_id', $org)->count(),
            'low_stock' => Stock::where('organization_id', $org)->whereHas('product')->whereHas('warehouse')->low()->count(),
        ];
    }

    private function infrastructure(string $org): array
    {
        return [
            'servers' => Server::where('organization_id', $org)->count(),
            'servers_with_problems' => Server::where('organization_id', $org)->whereIn('status', ['offline', 'warning'])->count(),
            'open_alerts' => InfrastructureAlert::where('organization_id', $org)->where('status', '!=', 'resolved')->count(),
        ];
    }

    private function security(string $org): array
    {
        return [
            'active_events' => SecurityEvent::where('organization_id', $org)->where('status', 'active')->count(),
            'suspicious_activities' => SuspiciousActivity::where('organization_id', $org)->whereIn('status', ['detected', 'investigating'])->count(),
        ];
    }

    /** Money is never added up across currencies. */
    private function perCurrency($query, string $sum): array
    {
        return $query->toBase()
            ->selectRaw("currency, ({$sum})::numeric(20,2) as amount")
            ->groupBy('currency')
            ->orderBy('currency')
            ->get()
            ->map(fn ($row) => ['currency' => $row->currency, 'amount' => (string) $row->amount])
            ->all();
    }
}
