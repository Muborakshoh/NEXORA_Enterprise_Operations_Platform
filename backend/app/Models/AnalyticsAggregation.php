<?php

namespace App\Models;

use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsAggregation extends Model
{
    use HasFactory, HasUuids, RecordsAudit;

    protected $table = 'analytics_aggregations';

    protected $fillable = [
        'organization_id',
        'name',
        'description',
        'data_source',
        'metric',
        'aggregation_type',
        'dimensions',
        'filters',
        'time_granularity',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'dimensions' => 'array',
            'filters' => 'array',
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
}
