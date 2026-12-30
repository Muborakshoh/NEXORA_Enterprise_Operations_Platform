<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AIRecommendation;
use App\Services\Ai\InsightService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class AIRecommendationController extends Controller
{
    use ParsesFilters;

    private const STATUSES = ['new', 'accepted', 'rejected', 'implemented'];

    public function index(Request $request): JsonResponse
    {
        $query = $this->recommendations($request);
        $this->applySearch($query, $request, ['title', 'description']);
        $this->applyValues($query, $request, ['type', 'category', 'impact', 'status']);

        return $this->page($request, $query->orderByDesc('created_at'), 'recommendations', [
            'summary' => $this->countByStatus($this->recommendations($request), self::STATUSES),
        ]);
    }

    private function recommendations(Request $request)
    {
        return AIRecommendation::where('organization_id', $request->user()->organization_id);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIRecommendation::class, $id);
        return $this->ok($item);
    }

    public function accept(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIRecommendation::class, $id);
        $item->update(['status' => 'accepted']);
        return $this->ok($item);
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIRecommendation::class, $id);
        $validated = $request->validate(['reason' => 'nullable|string']);
        $item->update([
            'status' => 'rejected',
            'metadata' => array_merge($item->metadata ?? [], ['rejection_reason' => $validated['reason'] ?? null]),
        ]);
        return $this->ok($item);
    }

    public function implement(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIRecommendation::class, $id);
        $item->update(['status' => 'implemented']);
        return $this->ok($item);
    }

    public function refresh(Request $request, InsightService $insights): JsonResponse
    {
        $insights->recommend($request->user());

        return $this->index($request);
    }
}
