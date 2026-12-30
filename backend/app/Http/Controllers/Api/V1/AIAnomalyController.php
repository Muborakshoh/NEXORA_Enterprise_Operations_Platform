<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AIAnomalyDetector;
use App\Models\AIAnomaly;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class AIAnomalyController extends Controller
{
    use ParsesFilters;

    /** Anomalies belong to an organization through their detector. */
    private function anomalies(Request $request)
    {
        return AIAnomaly::whereHas('detector', fn ($q) => $q->where('organization_id', $request->user()->organization_id));
    }

    public function detectorsIndex(Request $request): JsonResponse
    {
        $user = Auth::user();
        $query = AIAnomalyDetector::where('organization_id', $user->organization_id);

        if ($request->filled('search')) {
            $query->where('name', 'ilike', '%' . $request->get('search') . '%');
        }
        if ($request->has('algorithm')) {
            $query->whereIn('algorithm', (array) $request->get('algorithm'));
        }
        if ($request->has('enabled')) {
            $query->where('enabled', $request->boolean('enabled'));
        }

        $perPage = min(max((int) $request->get('per_page', 20), 1), 100);
        $items = $query->orderBy('updated_at', 'desc')->paginate($perPage);

        return response()->json([
            'detectors' => $items->items(),
            'total' => $items->total(),
        ]);
    }

    public function detectorsShow(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIAnomalyDetector::class, $id);
        return response()->json($item);
    }

    public function detectorsStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'data_source' => 'required|string',
            'metric' => 'required|string',
            'algorithm' => 'required|string|in:statistical,ml,isolation_forest,lstm,machine_learning,time_series,autoencoder,custom',
            'config' => 'nullable|array',
            'enabled' => 'nullable|boolean',
        ]);

        $validated['organization_id'] = Auth::user()->organization_id;
        $validated['created_by'] = Auth::id();

        $item = AIAnomalyDetector::create($validated);
        return response()->json($item, 201);
    }

    public function detectorsUpdate(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIAnomalyDetector::class, $id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'config' => 'nullable|array',
            'enabled' => 'nullable|boolean',
        ]);

        $item->update($validated);
        return response()->json($item);
    }

    public function detectorsDestroy(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIAnomalyDetector::class, $id);
        $item->delete();
        return response()->json(['message' => 'Detector deleted']);
    }

    public function detectorsToggle(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIAnomalyDetector::class, $id);
        $validated = $request->validate(['enabled' => 'required|boolean']);
        $item->update(['enabled' => $validated['enabled']]);
        return response()->json($item);
    }

    public function anomaliesIndex(Request $request): JsonResponse
    {
        $request->validate(['detector_id' => 'nullable|uuid']);
        $query = $this->anomalies($request)->with('detector');

        if ($request->has('detector_id')) {
            $query->where('detector_id', $request->get('detector_id'));
        }
        if ($request->has('severity')) {
            $query->whereIn('severity', (array) $request->get('severity'));
        }
        if ($request->has('status')) {
            $query->whereIn('status', (array) $request->get('status'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->get('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->get('date_to'));
        }

        $perPage = min(max((int) $request->get('per_page', 20), 1), 100);
        $items = $query->orderBy('created_at', 'desc')->paginate($perPage);

        $bySeverity = $this->anomalies($request)->selectRaw('severity, count(*) as c')->groupBy('severity')->pluck('c', 'severity');
        $byStatus = $this->anomalies($request)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        $summary = [
            'total' => (int) $byStatus->sum(),
            'by_severity' => collect(['low', 'medium', 'high', 'critical'])
                ->mapWithKeys(fn ($key) => [$key => (int) ($bySeverity[$key] ?? 0)]),
            'by_status' => collect(['detected', 'investigating', 'confirmed', 'resolved', 'false_positive'])
                ->mapWithKeys(fn ($key) => [$key => (int) ($byStatus[$key] ?? 0)]),
        ];

        return response()->json([
            'anomalies' => $items->items(),
            'total' => $items->total(),
            'summary' => $summary,
        ]);
    }

    public function anomaliesShow(Request $request, string $id): JsonResponse
    {
        $item = $this->anomalies($request)->with('detector')->findOrFail($id);
        return response()->json($item);
    }

    public function anomaliesUpdateStatus(Request $request, string $id): JsonResponse
    {
        $item = $this->anomalies($request)->findOrFail($id);
        $validated = $request->validate([
            'status' => 'required|string|in:detected,investigating,confirmed,resolved,false_positive',
        ]);
        $item->update(['status' => $validated['status']]);
        return response()->json($item);
    }

    public function anomaliesResolve(Request $request, string $id): JsonResponse
    {
        $item = $this->anomalies($request)->findOrFail($id);
        $validated = $request->validate(['resolution' => 'nullable|string']);
        $item->update([
            'status' => 'resolved',
            'resolved_at' => now(),
        ]);
        return response()->json($item);
    }
}
