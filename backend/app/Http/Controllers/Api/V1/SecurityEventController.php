<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\SecurityEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SecurityEventController extends Controller
{
    use ParsesFilters;

    private const RELATIONS = ['user:id,name,email', 'acknowledgedByUser:id,name,email'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(['user_id' => 'nullable|uuid']);
        $events = fn () => SecurityEvent::where('organization_id', $request->user()->organization_id);

        $query = $events()->with(self::RELATIONS);
        $this->applyValues($query, $request, ['type', 'severity', 'source', 'status', 'user_id', 'ip_address']);
        $this->applySearch($query, $request, ['title', 'description', 'ip_address']);
        $this->applyDates($query, $request);

        $severities = $events()->toBase()->selectRaw('severity, count(*) as c')->groupBy('severity')->pluck('c', 'severity');

        return $this->page($request, $query->orderByDesc('created_at'), 'events', [
            'summary' => $this->countByStatus($events(), ['active', 'acknowledged', 'resolved', 'false_positive'])
                + collect(['critical', 'high', 'medium', 'low', 'info'])
                    ->mapWithKeys(fn ($severity) => [$severity => (int) ($severities[$severity] ?? 0)])
                    ->all(),
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $event = SecurityEvent::where('organization_id', $request->user()->organization_id)
            ->with(self::RELATIONS)
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $event,
        ]);
    }

    public function acknowledge(Request $request, string $id): JsonResponse
    {
        $event = SecurityEvent::where('organization_id', $request->user()->organization_id)
            ->findOrFail($id);

        $event->review([
            'status' => 'acknowledged',
            'acknowledged' => true,
            'acknowledged_by' => $request->user()->id,
            'acknowledged_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'data' => $event->load(self::RELATIONS),
        ]);
    }

    public function resolve(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'resolution' => 'nullable|string|max:2000',
        ]);

        $event = SecurityEvent::where('organization_id', $request->user()->organization_id)
            ->findOrFail($id);

        $event->review([
            'status' => 'resolved',
            'resolved_at' => now(),
            'metadata' => array_merge($event->metadata ?? [], [
                'resolution' => $validated['resolution'] ?? null,
            ]),
        ]);

        return response()->json([
            'success' => true,
            'data' => $event->load(self::RELATIONS),
        ]);
    }

    public function markFalsePositive(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:2000',
        ]);

        $event = SecurityEvent::where('organization_id', $request->user()->organization_id)
            ->findOrFail($id);

        $event->review([
            'status' => 'false_positive',
            'metadata' => array_merge($event->metadata ?? [], [
                'false_positive_reason' => $validated['reason'] ?? null,
            ]),
        ]);

        return response()->json([
            'success' => true,
            'data' => $event->load(self::RELATIONS),
        ]);
    }
}
