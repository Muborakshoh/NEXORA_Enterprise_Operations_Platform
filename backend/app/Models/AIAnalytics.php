<?php

namespace App\Models;

use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AIAnalytics extends Model
{
    use HasFactory, HasUuids, RecordsAudit;

    protected $table = 'ai_analytics';

    protected $fillable = [
        'organization_id',
        'name',
        'description',
        'type',
        'data_source',
        'query',
        'schedule',
        'created_by',
        'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'query' => 'array',
            'schedule' => 'array',
            'last_run_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function results(): HasMany
    {
        return $this->hasMany(AIAnalyticsResult::class, 'analytics_id');
    }
}
