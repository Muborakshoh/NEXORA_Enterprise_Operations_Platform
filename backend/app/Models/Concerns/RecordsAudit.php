<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Services\SecurityLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Writes an audit record when a signed-in user changes the model. Only the names
 * of changed fields are kept: values may be personal data or secrets.
 *
 * A failure to write the record fails the change itself.
 */
trait RecordsAudit
{
    public static function bootRecordsAudit(): void
    {
        foreach (static::auditedEvents() as $event => $action) {
            static::registerModelEvent($event, function (self $model) use ($action) {
                $user = auth()->user();
                if (! $user instanceof User) {
                    return;
                }

                $fields = $action === 'update' ? array_keys(Arr::except($model->getChanges(), 'updated_at')) : [];

                SecurityLogger::audit(
                    $user,
                    $action,
                    Str::singular($model->getTable()),
                    (string) $model->getKey(),
                    Str::limit((string) ($model->name ?? $model->title ?? $model->invoice_number), 250, ''),
                    request(),
                    $fields ? ['fields' => $fields] : [],
                );
            });
        }
    }

    /** @return array<string, string> model event => audit action */
    protected static function auditedEvents(): array
    {
        return ['created' => 'create', 'updated' => 'update', 'deleted' => 'delete'];
    }
}
