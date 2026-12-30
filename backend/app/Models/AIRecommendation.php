<?php

namespace App\Models;

use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AIRecommendation extends Model
{
    use HasFactory, HasUuids, RecordsAudit;

    protected $table = 'ai_recommendations';

    protected $fillable = [
        'organization_id',
        'type',
        'category',
        'title',
        'description',
        'impact',
        'confidence',
        'source',
        'action_url',
        'metadata',
        'status',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'decimal:4',
            'metadata' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    /** Created by the platform itself; only what users do with them is audited. */
    protected static function auditedEvents(): array
    {
        return ['updated' => 'update'];
    }
}
