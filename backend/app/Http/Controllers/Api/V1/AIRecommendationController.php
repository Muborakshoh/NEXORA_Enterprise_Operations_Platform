<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AIRecommendation;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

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

    public function refresh(Request $request): JsonResponse
    {
        $user = Auth::user();
        $orgId = $user->organization_id;

        // Generate mock recommendations
        $types = ['cost_optimization', 'security', 'performance', 'operational'];
        $categories = ['infrastructure', 'security', 'finance'];
        $impacts = ['low', 'medium', 'high', 'critical'];

        for ($i = 0; $i < 3; $i++) {
            AIRecommendation::create([
                'organization_id' => $orgId,
                'type' => $types[array_rand($types)],
                'category' => $categories[array_rand($categories)],
                'title' => 'Recommendation ' . uniqid(),
                'description' => 'AI-generated recommendation based on system analysis.',
                'impact' => $impacts[array_rand($impacts)],
                'confidence' => rand(70, 99) / 100,
                'source' => 'ai_analysis',
                'status' => 'new',
            ]);
        }

        return $this->page($request, $this->recommendations($request)->where('status', 'new')->orderByDesc('created_at'), 'recommendations', [
            'summary' => $this->countByStatus($this->recommendations($request), self::STATUSES),
        ]);
    }
}
