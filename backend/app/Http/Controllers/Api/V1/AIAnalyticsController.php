<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\HidesSources;
use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AIAnalytics;
use App\Services\Ai\InsightService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class AIAnalyticsController extends Controller
{
    use HidesSources, ParsesFilters;

    public function __construct(private readonly InsightService $insights) {}

    public function index(Request $request): JsonResponse
    {
        $query = $this->visible(AIAnalytics::where('organization_id', $request->user()->organization_id), $request);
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
        $item = $this->visibleModel($request, AIAnalytics::class, $id);
        return $this->ok($item);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|string|in:trend,pattern,anomaly,correlation,outlier,trend_analysis,pattern_detection,correlation_analysis,forecasting,segmentation,clustering',
            'data_source' => ['required', ...$this->readableSource($request)],
            'query' => 'present|array',
            'schedule' => 'nullable|array',
            'schedule.frequency' => 'required_with:schedule|in:hourly,daily,weekly,monthly',
            'schedule.enabled' => 'required_with:schedule|boolean',
        ]);

        $this->insights->plan($validated['data_source'], $validated['query']);

        $validated['organization_id'] = Auth::user()->organization_id;
        $validated['created_by'] = Auth::id();

        $item = AIAnalytics::create($validated);
        return $this->ok($item->refresh(), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AIAnalytics::class, $id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'query' => 'sometimes|array',
            'schedule' => 'nullable|array',
            'schedule.frequency' => 'required_with:schedule|in:hourly,daily,weekly,monthly',
            'schedule.enabled' => 'required_with:schedule|boolean',
        ]);

        if (isset($validated['query'])) {
            $this->insights->plan($item->data_source, $validated['query']);
        }

        $item->update($validated);
        return $this->ok($item);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AIAnalytics::class, $id);
        $item->delete();
        return $this->ok(null);
    }

    public function run(Request $request, string $id): JsonResponse
    {
        $analytics = $this->visibleModel($request, AIAnalytics::class, $id);

        return $this->ok($this->insights->analyze($analytics));
    }

    public function results(Request $request, string $id): JsonResponse
    {
        $query = $this->visibleModel($request, AIAnalytics::class, $id)->results()->getQuery();

        return $this->page($request, $query->orderByDesc('started_at'), 'results');
    }

    public function toggleSchedule(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AIAnalytics::class, $id);
        $validated = $request->validate(['enabled' => 'required|boolean']);

        abort_if($item->schedule === null, 409, 'This analysis has no schedule.');

        $schedule = $item->schedule;
        $schedule['enabled'] = $validated['enabled'];
        $item->update(['schedule' => $schedule]);

        return $this->ok($item);
    }
}
