<?php

namespace App\Models;

use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AnalyticsDashboard extends Model
{
    use HasFactory, HasUuids, RecordsAudit;

    protected $fillable = [
        'organization_id',
        'name',
        'description',
        'widgets',
        'layout',
        'is_default',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'widgets' => 'array',
            'layout' => 'array',
            'is_default' => 'boolean',
        ];
    }
}
