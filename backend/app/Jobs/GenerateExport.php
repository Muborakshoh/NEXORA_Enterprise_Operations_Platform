<?php

namespace App\Jobs;

use App\Models\AnalyticsExport;
use App\Services\Analytics\ExportService;
use Illuminate\Database\Eloquent\Model;

class GenerateExport extends FileJob
{
    protected function record(): ?Model
    {
        return AnalyticsExport::find($this->id);
    }

    protected function begin(Model $record): void
    {
        $record->update(['status' => 'processing']);
    }

    protected function generate(Model $record): void
    {
        app(ExportService::class)->generate($record);
    }
}
