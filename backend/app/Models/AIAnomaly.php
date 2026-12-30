<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AIAnomaly extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'ai_anomalies';
    public $timestamps = false;

    protected $fillable = [
        'detector_id',
        'timestamp',
        'value',
        'expected_value',
        'deviation',
        'severity',
        'status',
        'context',
        'created_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'expected_value' => 'float',
            'deviation' => 'float',
            'context' => 'array',
            'timestamp' => 'datetime',
            'created_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function detector(): BelongsTo
    {
        return $this->belongsTo(AIAnomalyDetector::class, 'detector_id');
    }
}
