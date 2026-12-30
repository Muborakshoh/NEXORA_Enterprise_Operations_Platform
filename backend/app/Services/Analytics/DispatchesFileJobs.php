<?php

namespace App\Services\Analytics;

use App\Models\User;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Throwable;

trait DispatchesFileJobs
{
    /** A job that never reaches the queue must not leave its record "pending" for ever. */
    private function queue(object $job, Model $record): void
    {
        try {
            app(Dispatcher::class)->dispatch($job);
        } catch (Throwable $e) {
            report($e);
            $record->update(['status' => 'failed', 'error' => 'The job queue is not available. Please try again later.']);
        }
    }

    /** The author may have lost access since the record was created. */
    private function assertReadable(?string $userId, string $organizationId, string $source): void
    {
        $author = User::where('organization_id', $organizationId)->find($userId);

        if (! $author || ! in_array($source, $this->registry->idsFor($author), true)) {
            throw ValidationException::withMessages(['data_source' => ['The author no longer has access to this data source.']]);
        }
    }
}
