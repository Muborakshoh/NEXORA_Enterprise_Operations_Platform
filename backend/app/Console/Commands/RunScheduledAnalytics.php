<?php

namespace App\Console\Commands;

use App\Jobs\RunAiAnalysis;
use App\Models\AIAnalytics;
use App\Services\Analytics\ReportService;
use Illuminate\Console\Command;

class RunScheduledAnalytics extends Command
{
    protected $signature = 'analytics:run-due';

    protected $description = 'Starts the reports and AI analyses whose scheduled time has come';

    private const INTERVALS = ['hourly' => '1 hour', 'daily' => '1 day', 'weekly' => '1 week', 'monthly' => '1 month'];

    public function handle(ReportService $reports): int
    {
        $started = $reports->runDue();

        foreach (self::INTERVALS as $frequency => $interval) {
            $due = AIAnalytics::where('schedule->enabled', true)
                ->where('schedule->frequency', $frequency)
                ->where(fn ($q) => $q->whereNull('last_run_at')->orWhere('last_run_at', '<=', now()->sub($interval)))
                ->get();
            foreach ($due as $analytics) {
                // Set here as well, so that a slow queue does not collect the same analysis every minute.
                $analytics->update(['last_run_at' => now()]);
                RunAiAnalysis::dispatch($analytics->id);
                $started++;
            }
        }

        $this->info("Started: {$started}");

        return self::SUCCESS;
    }
}
