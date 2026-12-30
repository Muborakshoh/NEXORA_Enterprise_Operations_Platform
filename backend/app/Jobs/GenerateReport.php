<?php

namespace App\Jobs;

use App\Models\AnalyticsReportExecution;
use App\Services\Analytics\ReportService;
use Illuminate\Database\Eloquent\Model;

class GenerateReport extends FileJob
{
    protected function record(): ?Model
    {
        return AnalyticsReportExecution::find($this->id);
    }

    protected function begin(Model $record): void
    {
        $record->update(['status' => 'running', 'started_at' => now()]);
    }

    protected function generate(Model $record): void
    {
        app(ReportService::class)->generate($record);
    }
}
