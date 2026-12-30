<?php

namespace App\Models;

use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsReport extends Model
{
    use HasFactory, HasUuids, RecordsAudit;

    protected $table = 'analytics_reports';

    protected $fillable = [
        'organization_id',
        'name',
        'description',
        'type',
        'data_source',
        'query',
        'schedule',
        'format',
        'recipients',
        'created_by',
        'last_generated_at',
        'next_run_at',
    ];

    protected function casts(): array
    {
        return [
            'query' => 'array',
            'schedule' => 'array',
            'format' => 'array',
            'recipients' => 'array',
            'last_generated_at' => 'datetime',
            'next_run_at' => 'datetime',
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

    public function executions(): HasMany
    {
        return $this->hasMany(AnalyticsReportExecution::class, 'report_id');
    }
}
