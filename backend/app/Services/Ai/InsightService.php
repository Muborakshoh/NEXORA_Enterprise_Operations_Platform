<?php

namespace App\Services\Ai;

use App\Models\AIAnalytics;
use App\Models\AIAnalyticsResult;
use App\Models\AIAssistant;
use App\Models\AIRecommendation;
use App\Models\User;
use App\Services\Analytics\AggregationEngine;
use App\Services\Analytics\DataSourceRegistry;
use App\Services\OverviewService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Asks an AI provider about the organization's own numbers.
 * Only aggregated figures are sent, never personal data or whole records.
 */
class InsightService
{
    private const LEVELS = ['low', 'medium', 'high', 'critical'];
    private const INSIGHTS = ['trend', 'pattern', 'anomaly', 'correlation', 'outlier'];
    private const RECOMMENDATIONS = ['optimization', 'cost_saving', 'performance', 'security', 'compliance', 'growth', 'risk_mitigation'];
    private const CATEGORIES = ['infrastructure', 'finance', 'inventory', 'crm', 'security', 'operations'];

    private const MAX_ROWS = 200;

    /** Columns that point at people or records; a model could not interpret them anyway. */
    private const NOT_SENT = ['uuid'];

    public function __construct(
        private readonly AiProvider $provider,
        private readonly AggregationEngine $engine,
        private readonly DataSourceRegistry $registry,
        private readonly OverviewService $overview,
    ) {}

    /** Rejects a query that analyze() could not run. */
    public function plan(string $source, array $query): void
    {
        foreach ($this->specifications($source, $query) as $spec) {
            $this->engine->plan($spec);
        }
    }

    public function analyze(AIAnalytics $analytics): AIAnalyticsResult
    {
        $assistant = $this->assistant($analytics->organization_id);
        $startedAt = now();
        // Also after a failure: a schedule must not repeat it every minute.
        $analytics->update(['last_run_at' => $startedAt]);

        $data = [];
        $records = 0;
        foreach ($this->specifications($analytics->data_source, $analytics->query ?? []) as $spec) {
            $result = $this->engine->run($analytics->organization_id, $spec);
            $records = max($records, $result['metadata']['total_records']);
            $data[] = [
                'metric' => $spec['metric'] ?? 'number of records',
                'aggregation' => $spec['aggregation_type'],
                'period' => $spec['time_granularity'],
                'rows' => array_slice($result['data'], -self::MAX_ROWS),
            ];
        }
        abort_if($records === 0, 409, 'There is no data to analyze yet.');

        $answer = $this->ask(
            $assistant,
            'You analyze business data. Use only the figures given; never invent numbers. Answer with a JSON object: '
            .'{"summary": string, "insights": [{"type": one of '.implode('|', self::INSIGHTS).', "title": string, "description": string, '
            .'"confidence": number 0-1, "severity": one of '.implode('|', self::LEVELS).'}], "recommendations": [string]}. At most 5 insights.',
            ['analysis' => $analytics->type, 'source' => $this->registry->get($analytics->data_source)['description'], 'data' => $data],
            [
                'summary' => 'required|string|max:5000',
                'insights' => 'present|array|max:20',
                'insights.*.type' => 'required|in:'.implode(',', self::INSIGHTS),
                'insights.*.title' => 'required|string|max:255',
                'insights.*.description' => 'required|string|max:5000',
                'insights.*.confidence' => 'required|numeric|between:0,1',
                'insights.*.severity' => 'nullable|in:'.implode(',', self::LEVELS),
                'recommendations' => 'nullable|array|max:20',
                'recommendations.*' => 'string|max:2000',
            ],
        );

        return AIAnalyticsResult::create([
            'analytics_id' => $analytics->id,
            'status' => 'completed',
            'result' => [
                'summary' => ['text' => $answer['summary'], 'total_records' => $records, 'assistant' => $assistant->name, 'model' => $assistant->model],
                'insights' => $answer['insights'],
                'recommendations' => $answer['recommendations'] ?? [],
            ],
            'started_at' => $startedAt,
            'completed_at' => now(),
        ]);
    }

    /** Replaces the untouched recommendations with new ones for the current figures. */
    public function recommend(User $user): void
    {
        $assistant = $this->assistant($user->organization_id);

        $answer = $this->ask(
            $assistant,
            'You advise a company on its operations. Base every recommendation on the figures given; never invent numbers. '
            .'If nothing needs attention, return an empty list. Answer with a JSON object: {"recommendations": [{"type": one of '
            .implode('|', self::RECOMMENDATIONS).', "category": one of '.implode('|', self::CATEGORIES).', "title": string, "description": string, '
            .'"impact": one of '.implode('|', self::LEVELS).', "confidence": number 0-1}]}. At most 5.',
            // Everybody with ai.view reads the answer, but not everybody may see the security module.
            ['figures' => Arr::except($this->overview->figures($user), 'security')],
            [
                'recommendations' => 'present|array|max:20',
                'recommendations.*.type' => 'required|in:'.implode(',', self::RECOMMENDATIONS),
                'recommendations.*.category' => 'required|in:'.implode(',', self::CATEGORIES),
                'recommendations.*.title' => 'required|string|max:255',
                'recommendations.*.description' => 'required|string|max:5000',
                'recommendations.*.impact' => 'required|in:'.implode(',', self::LEVELS),
                'recommendations.*.confidence' => 'required|numeric|between:0,1',
            ],
        );

        DB::transaction(function () use ($user, $assistant, $answer) {
            AIRecommendation::where('organization_id', $user->organization_id)->where('status', 'new')->delete();
            foreach ($answer['recommendations'] as $item) {
                AIRecommendation::create($item + [
                    'organization_id' => $user->organization_id,
                    'source' => "{$assistant->provider}: {$assistant->model}",
                    'status' => 'new',
                ]);
            }
        });
    }

    /** The first assistant that can really answer. */
    private function assistant(string $organizationId): AIAssistant
    {
        $assistant = AIAssistant::where('organization_id', $organizationId)
            ->where('is_active', true)
            ->oldest()
            ->get()
            ->first($this->provider->isConfigured(...));

        abort_unless($assistant, 503, 'AI is not available: no active assistant is connected to an AI provider.');

        return $assistant;
    }

    private function ask(AIAssistant $assistant, string $system, array $data, array $rules): array
    {
        $text = $this->provider->complete(
            $assistant,
            [['role' => 'user', 'content' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]],
            $system,
            json: true,
        );

        $answer = json_decode($text, true);
        $validator = Validator::make(is_array($answer) ? $answer : [], $rules);
        if ($validator->fails()) {
            throw new HttpException(502, 'The AI provider returned an answer that could not be read. Please try again.');
        }

        return $validator->validated();
    }

    private function specifications(string $source, array $query): array
    {
        $fields = $this->registry->get($source)['fields'];
        $common = [
            'data_source' => $source,
            'dimensions' => array_values(array_filter(
                $query['dimensions'] ?? [],
                fn ($d) => ! in_array($fields[$d]['type'] ?? null, self::NOT_SENT, true),
            )),
            'filters' => $query['filters'] ?? [],
            'time_range' => $query['time_range'] ?? null,
            'time_granularity' => $query['time_granularity'] ?? 'month',
        ];

        if (empty($query['metrics'])) {
            return [$common + ['metric' => null, 'aggregation_type' => 'count']];
        }

        return array_map(fn ($metric) => $common + ['metric' => $metric, 'aggregation_type' => 'sum'], array_values($query['metrics']));
    }
}
