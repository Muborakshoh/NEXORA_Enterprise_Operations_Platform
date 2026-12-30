<?php

namespace App\Services\Ai;

use App\Models\AIAnomaly;
use App\Models\AIAnomalyDetector;
use App\Services\Analytics\AggregationEngine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Compares each finished day with the days before it (a rolling z-score).
 * Plain statistics over the organization's data; no AI provider is involved.
 */
class AnomalyService
{
    /** Metric that counts rows instead of adding up a column. */
    public const RECORDS = 'records';

    /** Standard deviations from the mean that count as an anomaly. */
    private const THRESHOLDS = ['low' => 4.0, 'medium' => 3.0, 'high' => 2.0];

    private const DEFAULT_WINDOW = 30;
    public const MIN_WINDOW = 7;
    public const MAX_WINDOW = 90;

    public function __construct(private readonly AggregationEngine $engine) {}

    /** Rejects a detector that run() could not run. */
    public function plan(string $source, string $metric): void
    {
        $this->engine->plan($this->specification($source, $metric, 1));
    }

    /** @return array{days_checked: int, anomalies_found: int} only new anomalies are counted */
    public function run(AIAnomalyDetector $detector): array
    {
        $config = $detector->config ?? [];
        $window = min(max((int) ($config['window_size'] ?? self::DEFAULT_WINDOW), self::MIN_WINDOW), self::MAX_WINDOW);
        $threshold = (float) ($config['threshold'] ?? 0) ?: self::THRESHOLDS[$config['sensitivity'] ?? 'medium'];

        $result = $this->engine->run(
            $detector->organization_id,
            $this->specification($detector->data_source, $detector->metric, $window * 2),
        );

        $checked = 0;
        $anomalies = [];
        foreach ($this->series($result['data']) as $currency => $days) {
            $values = array_values($days);
            $dates = array_keys($days);

            for ($i = max(self::MIN_WINDOW, count($values) - $window); $i < count($values); $i++) {
                $checked++;
                $baseline = array_slice($values, max(0, $i - $window), min($window, $i));
                $mean = array_sum($baseline) / count($baseline);
                $variance = array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $baseline)) / count($baseline);
                // A perfectly even history would make any change infinitely unusual.
                $spread = max(sqrt($variance), abs($mean) * 0.1, 0.5);
                $score = ($values[$i] - $mean) / $spread;

                if (abs($score) >= $threshold) {
                    $anomalies[] = [
                        'timestamp' => CarbonImmutable::parse($dates[$i], 'UTC'),
                        'value' => $values[$i],
                        'expected_value' => round($mean, 6),
                        // Percent, as the page shows it.
                        'deviation' => $mean == 0 ? 100.0 : round(($values[$i] - $mean) / abs($mean) * 100, 2),
                        'severity' => $this->severity(abs($score) / $threshold),
                        'context' => array_filter(['currency' => $currency ?: null]) + ['period' => 'day', 'baseline_days' => count($baseline), 'z_score' => round($score, 2)],
                    ];
                }
            }
        }

        return ['days_checked' => $checked, 'anomalies_found' => $this->store($detector, $anomalies)];
    }

    private function store(AIAnomalyDetector $detector, array $anomalies): int
    {
        return DB::transaction(function () use ($detector, $anomalies) {
            // One run at a time, so that a day is not reported twice.
            AIAnomalyDetector::whereKey($detector->id)->lockForUpdate()->firstOrFail();

            $key = fn ($timestamp, $context) => $timestamp->toDateString().'|'.($context['currency'] ?? '');
            $known = AIAnomaly::where('detector_id', $detector->id)->get(['timestamp', 'context'])
                ->mapWithKeys(fn (AIAnomaly $a) => [$key($a->timestamp, $a->context) => true]);

            $new = array_filter($anomalies, fn ($a) => ! isset($known[$key($a['timestamp'], $a['context'])]));
            foreach ($new as $anomaly) {
                AIAnomaly::create($anomaly + ['detector_id' => $detector->id, 'status' => 'detected', 'created_at' => now()]);
            }

            return count($new);
        });
    }

    /** Values per day without gaps, separately for each currency. */
    private function series(array $points): array
    {
        $found = [];
        foreach ($points as $point) {
            $found[$point['dimensions']['currency'] ?? ''][substr($point['timestamp'], 0, 10)] = (float) $point['value'];
        }

        $yesterday = CarbonImmutable::now('UTC')->subDay()->startOfDay();
        $series = [];
        foreach ($found as $currency => $values) {
            for ($day = CarbonImmutable::parse(min(array_keys($values)), 'UTC'); $day->lte($yesterday); $day = $day->addDay()) {
                $series[$currency][$day->toDateString()] = $values[$day->toDateString()] ?? 0.0;
            }
        }

        return $series;
    }

    private function severity(float $ratio): string
    {
        return match (true) {
            $ratio >= 3 => 'critical',
            $ratio >= 2 => 'high',
            $ratio >= 1.5 => 'medium',
            default => 'low',
        };
    }

    /** Today is left out: it is not over yet. */
    private function specification(string $source, string $metric, int $days): array
    {
        $today = CarbonImmutable::now('UTC')->startOfDay();
        $counting = $metric === self::RECORDS;

        return [
            'data_source' => $source,
            'metric' => $counting ? null : $metric,
            'aggregation_type' => $counting ? 'count' : 'sum',
            'time_granularity' => 'day',
            'time_range' => ['type' => 'absolute', 'absolute' => [
                'start' => $today->subDays($days)->toDateString(),
                'end' => $today->subDay()->toDateString(),
            ]],
        ];
    }
}
