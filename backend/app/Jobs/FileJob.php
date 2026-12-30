<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Generates the file of one record and keeps the status of the record. */
abstract class FileJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable;

    public int $tries = 1;

    /** Below the --timeout of the worker, so that failed() still runs. */
    public int $timeout = 80;

    public function __construct(public readonly string $id) {}

    abstract protected function record(): ?Model;

    abstract protected function begin(Model $record): void;

    abstract protected function generate(Model $record): void;

    public function handle(): void
    {
        $record = $this->record();
        // Deleted, or already done by another delivery of the same message.
        if ($record === null || $record->status !== 'pending') {
            return;
        }

        $this->begin($record);
        try {
            $this->generate($record);
        } catch (ValidationException $e) {
            // The user can do something about it.
            $this->markFailed($e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $this->markFailed('The file could not be generated.');
        }
    }

    /** Called when the worker was stopped, for example by the timeout. */
    public function failed(?Throwable $e): void
    {
        $this->markFailed('The file could not be generated in time.');
    }

    private function markFailed(string $message): void
    {
        $this->record()?->update(['status' => 'failed', 'error' => $message]);
    }
}
