<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\HidesSources;
use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AIAnomalyDetector;
use App\Models\AIAnomaly;
use App\Services\Ai\AnomalyService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class AIAnomalyController extends Controller
{
    use HidesSources, ParsesFilters;

    private const STATUSES = ['detected', 'investigating', 'confirmed', 'resolved', 'false_positive'];

    public function __construct(private readonly AnomalyService $service) {}

    /** Anomalies belong to an organization through their detector. */
    private function anomalies(Request $request)
    {
        return AIAnomaly::whereHas('detector', fn ($q) => $this->visible($q->where('organization_id', $request->user()->organization_id), $request));
    }

    public function detectorsIndex(Request $request): JsonResponse
    {
        $query = $this->visible(AIAnomalyDetector::where('organization_id', $request->user()->organization_id), $request);
        $this->applySearch($query, $request, ['name', 'description', 'metric']);
        $this->applyValues($query, $request, ['algorithm']);
        $this->applyFlag($query, $request, 'enabled');

        return $this->page($request, $query->orderByDesc('created_at'), 'detectors');
    }

    public function detectorsShow(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AIAnomalyDetector::class, $id);
        return $this->ok($item);
    }

    public function detectorsStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'data_source' => ['required', ...$this->readableSource($request)],
            'metric' => 'required|string|max:255',
            // The only one that is implemented.
            'algorithm' => 'required|string|in:statistical',
            'config' => 'nullable|array',
            'config.sensitivity' => 'nullable|in:low,medium,high',
            'config.window_size' => 'nullable|integer|between:'.AnomalyService::MIN_WINDOW.','.AnomalyService::MAX_WINDOW,
            'config.threshold' => 'nullable|numeric|between:1,20',
            'enabled' => 'sometimes|boolean',
        ]);

        $this->service->plan($validated['data_source'], $validated['metric']);

        $validated['organization_id'] = Auth::user()->organization_id;
        $validated['created_by'] = Auth::id();

        $item = AIAnomalyDetector::create($validated);
        return $this->ok($item->refresh(), 201);
    }

    public function detectorsUpdate(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AIAnomalyDetector::class, $id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'config' => 'nullable|array',
            'config.sensitivity' => 'nullable|in:low,medium,high',
            'config.window_size' => 'nullable|integer|between:'.AnomalyService::MIN_WINDOW.','.AnomalyService::MAX_WINDOW,
            'config.threshold' => 'nullable|numeric|between:1,20',
            'enabled' => 'sometimes|boolean',
        ]);

        $item->update($validated);
        return $this->ok($item);
    }

    public function detectorsDestroy(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AIAnomalyDetector::class, $id);
        $item->delete();
        return $this->ok(null);
    }

    public function detectorsToggle(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AIAnomalyDetector::class, $id);
        $validated = $request->validate(['enabled' => 'required|boolean']);
        $item->update(['enabled' => $validated['enabled']]);
        return $this->ok($item);
    }

    public function detectorsRun(Request $request, string $id): JsonResponse
    {
        return $this->ok($this->service->run($this->visibleModel($request, AIAnomalyDetector::class, $id)));
    }

    public function anomaliesIndex(Request $request): JsonResponse
    {
        $request->validate(['detector_id' => 'nullable|uuid']);

        $query = $this->anomalies($request)->with('detector');
        $this->applyValues($query, $request, ['detector_id', 'severity', 'status']);
        $this->applyDates($query, $request);

        return $this->page($request, $query->orderByDesc('created_at'), 'anomalies', [
            'summary' => $this->countByStatus($this->anomalies($request), self::STATUSES),
        ]);
    }

    public function anomaliesShow(Request $request, string $id): JsonResponse
    {
        $item = $this->anomalies($request)->with('detector')->findOrFail($id);
        return $this->ok($item);
    }

    public function anomaliesUpdateStatus(Request $request, string $id): JsonResponse
    {
        $item = $this->anomalies($request)->findOrFail($id);

        $validated = $request->validate(['status' => ['required', Rule::in(self::STATUSES)]]);

        $item->update([
            'status' => $validated['status'],
            'resolved_at' => $validated['status'] === 'resolved' ? now() : null,
        ]);

        return $this->ok($item);
    }

    public function anomaliesResolve(Request $request, string $id): JsonResponse
    {
        $item = $this->anomalies($request)->findOrFail($id);
        $validated = $request->validate(['resolution' => 'nullable|string|max:2000']);
        $item->update([
            'status' => 'resolved',
            'resolved_at' => now(),
            'context' => array_merge($item->context ?? [], ['resolution' => $validated['resolution'] ?? null]),
        ]);
        return $this->ok($item);
    }
}
