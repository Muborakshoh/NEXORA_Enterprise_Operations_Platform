<?php

namespace App\Models;

use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AIAssistant extends Model
{
    use HasFactory, HasUuids, RecordsAudit;

    protected $table = 'ai_assistants';

    protected $fillable = [
        'organization_id',
        'name',
        'description',
        'model',
        'capabilities',
        'config',
        'api_key',
        'provider',
        'is_active',
        'created_by',
    ];

    protected $hidden = ['api_key'];

    protected $appends = ['has_api_key'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'capabilities' => 'array',
            'config' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected function hasApiKey(): Attribute
    {
        return Attribute::get(fn () => ! empty($this->attributes['api_key']));
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(AIConversation::class, 'assistant_id');
    }
}
