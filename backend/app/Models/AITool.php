<?php

namespace App\Models;

use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AITool extends Model
{
    use HasFactory, HasUuids, RecordsAudit;

    protected $table = 'ai_tools';

    protected $fillable = [
        'organization_id',
        'name',
        'description',
        'category',
        'parameters',
        'return_type',
        'enabled',
    ];

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
            'enabled' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function executions(): HasMany
    {
        return $this->hasMany(AIToolExecution::class, 'tool_id');
    }
}
