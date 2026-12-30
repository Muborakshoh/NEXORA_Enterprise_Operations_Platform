<?php

namespace App\Models;

use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoice extends Model
{
    use HasFactory, HasUuids, RecordsAudit, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'invoice_number',
        'customer_id',
        'status',
        'items',
        'subtotal',
        'tax_amount',
        'tax_rate',
        'discount_amount',
        'discount_rate',
        'total',
        'currency',
        'issue_date',
        'due_date',
        'paid_date',
        'notes',
        'terms',
        'payment_terms',
        'created_by',
    ];

    protected $appends = ['is_overdue'];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'discount_rate' => 'decimal:2',
            'total' => 'decimal:2',
            'issue_date' => 'date',
            'due_date' => 'date',
            'paid_date' => 'date',
        ];
    }

    /** Adds paid_amount: the sum of the payments that were not refunded. */
    public function scopeWithPaid($query)
    {
        return $query->withSum(['payments as paid_amount' => fn ($q) => $q->where('status', 'completed')], 'amount');
    }

    public function scopeOverdue($query)
    {
        return $query->whereIn('status', ['sent', 'partially_paid'])->where('due_date', '<', now()->toDateString());
    }

    public function getIsOverdueAttribute(): bool
    {
        return in_array($this->status, ['sent', 'partially_paid'], true) && $this->due_date?->isBefore(now()->startOfDay());
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
