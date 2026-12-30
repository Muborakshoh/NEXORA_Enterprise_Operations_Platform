<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AIAnalytics;
use App\Models\AIAnalyticsResult;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class AIAnalyticsController extends Controller
{
    use ParsesFilters;

    public function index(Request $request): JsonResponse
    {
        $query = AIAnalytics::where('organization_id', $request->user()->organization_id);
        $this->applySearch($query, $request, ['name', 'description']);
        $this->applyValues($query, $request, ['type', 'data_source']);
        $scheduled = $this->flag($request, 'scheduled');
        if ($scheduled !== null) {
            $query->whereNull('schedule', not: $scheduled);
        }

        return $this->page($request, $query->orderByDesc('created_at'), 'analytics');
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIAnalytics::class, $id);
        return $this->ok($item);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|string|in:trend,pattern,anomaly,correlation,outlier,trend_analysis,pattern_detection,correlation_analysis,forecasting,segmentation,clustering',
            'data_source' => 'required|string|max:255',
            'query' => 'required|array',
            'schedule' => 'nullable|array',
            'schedule.frequency' => 'required_with:schedule|in:hourly,daily,weekly,monthly',
            'schedule.enabled' => 'required_with:schedule|boolean',
            'schedule.last_run_at' => 'nullable|date',
            'schedule.next_run_at' => 'nullable|date',
        ]);

        $validated['organization_id'] = Auth::user()->organization_id;
        $validated['created_by'] = Auth::id();

        $item = AIAnalytics::create($validated);
        return $this->ok($item->refresh(), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIAnalytics::class, $id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'query' => 'sometimes|required|array',
            'schedule' => 'nullable|array',
            'schedule.frequency' => 'required_with:schedule|in:hourly,daily,weekly,monthly',
            'schedule.enabled' => 'required_with:schedule|boolean',
            'schedule.last_run_at' => 'nullable|date',
            'schedule.next_run_at' => 'nullable|date',
        ]);

        $item->update($validated);
        return $this->ok($item);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIAnalytics::class, $id);
        $item->delete();
        return $this->ok(null);
    }

    public function run(Request $request, string $id): JsonResponse
    {
        $analytics = $this->orgModel($request, AIAnalytics::class, $id);

        $result = AIAnalyticsResult::create([
            'analytics_id' => $analytics->id,
            'status' => 'completed',
            'result' => [
                'summary' => ['total_records' => 0, 'analyzed_at' => now()->toIso8601String()],
                'insights' => [],
                'visualizations' => [],
                'recommendations' => [],
            ],
            'started_at' => now(),
            'completed_at' => now(),
        ]);

        $analytics->update(['last_run_at' => now()]);

        return $this->ok($result);
    }

    public function results(Request $request, string $id): JsonResponse
    {
        $query = $this->orgModel($request, AIAnalytics::class, $id)->results()->getQuery();

        return $this->page($request, $query->orderByDesc('started_at'), 'results');
    }

    public function toggleSchedule(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIAnalytics::class, $id);
        $validated = $request->validate(['enabled' => 'required|boolean']);

        abort_if($item->schedule === null, 409, 'This analysis has no schedule.');

        $schedule = $item->schedule;
        $schedule['enabled'] = $validated['enabled'];
        $item->update(['schedule' => $schedule]);

        return $this->ok($item);
    }
}
