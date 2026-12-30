<?php

namespace App\Models;

use App\Models\Concerns\ClosesOnce;
use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SuspiciousActivity extends Model
{
    use ClosesOnce, HasFactory, HasUuids, RecordsAudit;

    protected $fillable = [
        'organization_id',
        'type',
        'confidence',
        'title',
        'description',
        'user_id',
        'ip_address',
        'indicators',
        'status',
        'reviewed',
        'reviewed_by',
        'reviewed_at',
        'resolution',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'integer',
            'indicators' => 'array',
            'reviewed' => 'boolean',
            'reviewed_at' => 'datetime',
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

    public function reviewedByUser()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Created by the platform itself; only what users do with them is audited. */
    protected static function auditedEvents(): array
    {
        return ['updated' => 'update'];
    }
}
