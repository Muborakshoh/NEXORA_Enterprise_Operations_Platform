<?php

namespace App\Jobs;

use App\Models\AIAnalytics;
use App\Models\AIAnalyticsResult;
use App\Services\Ai\InsightService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** A scheduled run: nobody is waiting, so an error is kept as a failed result. */
class RunAiAnalysis implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $id) {}

    public function handle(InsightService $insights): void
    {
        $analytics = AIAnalytics::find($this->id);
        if ($analytics === null) {
            return;
        }

        $startedAt = now();
        try {
            $insights->analyze($analytics);
        } catch (Throwable $e) {
            $expected = $e instanceof HttpExceptionInterface;
            if (! $expected) {
                report($e);
            }
            AIAnalyticsResult::create([
                'analytics_id' => $analytics->id,
                'status' => 'failed',
                'error' => $expected ? $e->getMessage() : 'The analysis failed.',
                'started_at' => $startedAt,
                'completed_at' => now(),
            ]);
        }
    }
}
