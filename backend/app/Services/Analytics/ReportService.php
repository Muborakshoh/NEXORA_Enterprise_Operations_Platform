<?php

namespace App\Services\Analytics;

use App\Jobs\GenerateReport;
use App\Models\AnalyticsReport;
use App\Models\AnalyticsReportExecution;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReportService
{
    use DispatchesFileJobs;

    private const KEEP_DAYS = 30;

    public function __construct(
        private readonly AggregationEngine $engine,
        private readonly DataSourceRegistry $registry,
        private readonly TableWriter $writer,
    ) {}

    public function create(User $actor, array $data): AnalyticsReport
    {
        $this->plan($data['data_source'], $data['query']);

        return AnalyticsReport::create($data + [
            'organization_id' => $actor->organization_id,
            'created_by' => $actor->id,
            'next_run_at' => $this->nextRun($data['schedule'] ?? null),
        ]);
    }

    public function update(AnalyticsReport $report, array $data): AnalyticsReport
    {
        if (isset($data['query'])) {
            $this->plan($report->data_source, $data['query']);
        }
        if (array_key_exists('schedule', $data)) {
            $data['next_run_at'] = $this->nextRun($data['schedule']);
        }
        $report->update($data);

        return $report;
    }

    public function delete(AnalyticsReport $report): void
    {
        $files = AnalyticsReportExecution::where('report_id', $report->id)->pluck('file_path');
        $report->delete();
        $files->each($this->writer->delete(...));
    }

    public function start(AnalyticsReport $report, string $format): AnalyticsReportExecution
    {
        $execution = AnalyticsReportExecution::create(['report_id' => $report->id, 'format' => $format, 'status' => 'pending']);
        $this->queue(new GenerateReport($execution->id), $execution);

        return $execution->refresh();
    }

    /** Runs on a worker. */
    public function generate(AnalyticsReportExecution $execution): void
    {
        $report = $execution->report;
        $this->assertReadable($report->created_by, $report->organization_id, $report->data_source);

        $rows = [];
        $dimensions = [];
        foreach ($this->specifications($report->data_source, $report->query) as $spec) {
            $result = $this->engine->run($report->organization_id, $spec);
            if ($result['metadata']['truncated']) {
                throw ValidationException::withMessages(['query' => [
                    'The report has more than '.AggregationEngine::MAX_POINTS.' groups. Use fewer dimensions or add a filter.',
                ]]);
            }
            foreach ($result['data'] as $point) {
                $dimensions += $point['dimensions'] ?? [];
                $rows[] = [$spec, $point];
            }
        }

        $dimensions = array_keys($dimensions);
        $timed = ! empty($report->query['time_granularity']);
        $table = array_map(fn (array $row) => [
            $row[0]['metric'] ?? 'records',
            $row[0]['aggregation_type'],
            ...($timed ? [substr($row[1]['timestamp'], 0, 16)] : []),
            ...array_map(fn ($d) => $row[1]['dimensions'][$d] ?? null, $dimensions),
            $row[1]['value_exact'] ?? $row[1]['value'],
            $row[1]['count'],
        ], $rows);

        $limit = TableWriter::MAX_ROWS[$execution->format];
        if (count($table) > $limit) {
            throw ValidationException::withMessages(['query' => ["The report has more than {$limit} rows, which is too many for this format."]]);
        }

        $file = $this->writer->write(
            $execution->format,
            "reports/{$report->organization_id}",
            $report->name,
            ['metric', 'aggregation', ...($timed ? ['period'] : []), ...$dimensions, 'value', 'records'],
            $table,
        );

        $execution->update($file + [
            'status' => 'completed',
            'completed_at' => now(),
            'result_url' => "/analytics/report-executions/{$execution->id}/download",
        ]);
        $report->update(['last_generated_at' => now()]);
    }

    /** Starts every report whose time has come. A missed time is made up for once. */
    public function runDue(): int
    {
        // Schedules saved before next_run_at existed.
        AnalyticsReport::whereNull('next_run_at')->where('schedule->enabled', true)->get()
            ->each(fn (AnalyticsReport $report) => $report->update(['next_run_at' => $this->nextRun($report->schedule)]));

        $started = 0;
        foreach (AnalyticsReport::where('next_run_at', '<=', now())->pluck('id') as $id) {
            $report = DB::transaction(function () use ($id) {
                // Two schedulers must not both start it.
                $report = AnalyticsReport::whereKey($id)->where('next_run_at', '<=', now())->lockForUpdate()->first();
                $report?->update(['next_run_at' => $this->nextRun($report->schedule)]);

                return $report;
            });
            foreach ($report?->format ?: ($report ? ['csv'] : []) as $format) {
                $this->start($report, $format);
                $started++;
            }
        }

        return $started;
    }

    /** The files are deleted, the history of runs stays. */
    public function expire(): int
    {
        $old = AnalyticsReportExecution::whereNotNull('file_path')->where('completed_at', '<=', now()->subDays(self::KEEP_DAYS))->get();
        foreach ($old as $execution) {
            $this->writer->delete($execution->file_path);
            $execution->update(['file_path' => null, 'result_url' => null]);
        }

        return $old->count();
    }

    /** The next time after now, counted in the time zone of the schedule. */
    public function nextRun(?array $schedule): ?CarbonImmutable
    {
        if (empty($schedule['enabled'])) {
            return null;
        }

        $now = CarbonImmutable::now($schedule['timezone'] ?? 'UTC');
        [$hour, $minute] = array_map('intval', explode(':', $schedule['time'] ?? '08:00'));
        $day = $schedule['day_of_month'] ?? 1;

        // The 31st of a short month is its last day.
        $inMonth = fn (CarbonImmutable $month) => $month->startOfMonth()
            ->setDay(min($day, $month->daysInMonth))->setTime($hour, $minute);

        $frequency = $schedule['frequency'];
        $first = $now->startOfMonth();
        for ($i = 0; ; $i++) {
            $candidate = match ($frequency) {
                'daily' => $now->startOfDay()->addDays($i)->setTime($hour, $minute),
                'weekly' => $now->startOfDay()->addDays($i)->setTime($hour, $minute),
                'monthly' => $inMonth($first->addMonths($i)),
                'quarterly' => $inMonth($now->startOfQuarter()->addMonths(3 * $i)),
                'yearly' => $inMonth($now->startOfYear()->addYears($i)),
            };
            $dayMatches = $frequency !== 'weekly' || $candidate->dayOfWeek === (int) ($schedule['day_of_week'] ?? 1);
            if ($dayMatches && $candidate->gt($now)) {
                return $candidate->utc();
            }
        }
    }

    /** Rejects a query that generate() could not run. */
    private function plan(string $source, array $query): void
    {
        foreach ($this->specifications($source, $query) as $spec) {
            $this->engine->plan($spec);
        }
    }

    /** One aggregation per metric; without metrics the rows are counted. */
    private function specifications(string $source, array $query): array
    {
        $common = [
            'data_source' => $source,
            'dimensions' => $query['dimensions'] ?? [],
            'filters' => $query['filters'] ?? [],
            'time_range' => $query['time_range'] ?? null,
            'time_granularity' => $query['time_granularity'] ?? null,
        ];
        $aggregation = $query['aggregation'] ?? 'sum';

        if (empty($query['metrics']) || in_array($aggregation, ['count', 'group_by'], true)) {
            return [$common + ['metric' => null, 'aggregation_type' => 'count']];
        }

        return array_map(fn ($metric) => $common + ['metric' => $metric, 'aggregation_type' => $aggregation], array_values($query['metrics']));
    }
}
