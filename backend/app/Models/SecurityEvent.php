<?php

namespace App\Models;

use App\Models\Concerns\ClosesOnce;
use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SecurityEvent extends Model
{
    use ClosesOnce, HasFactory, HasUuids, RecordsAudit;

    protected $fillable = [
        'organization_id',
        'type',
        'severity',
        'title',
        'description',
        'source',
        'user_id',
        'ip_address',
        'user_agent',
        'resource_type',
        'resource_id',
        'metadata',
        'status',
        'acknowledged',
        'acknowledged_by',
        'acknowledged_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'acknowledged' => 'boolean',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function acknowledgedByUser()
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    /** Created by the platform itself; only what users do with them is audited. */
    protected static function auditedEvents(): array
    {
        return ['updated' => 'update'];
    }
}
