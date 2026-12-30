<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\HidesSources;
use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AITool;
use App\Models\AIToolExecution;
use App\Services\Ai\ToolService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class AIToolController extends Controller
{
    use HidesSources, ParsesFilters;

    public function index(Request $request): JsonResponse
    {
        $query = AITool::where('organization_id', $request->user()->organization_id);
        $this->applySearch($query, $request, ['name', 'description']);
        $this->applyValues($query, $request, ['category']);
        $this->applyFlag($query, $request, 'enabled');

        return $this->page($request, $query->orderBy('name'), 'tools');
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AITool::class, $id);
        return $this->ok($item);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'required|string',
            'category' => 'required|string|in:data_query',
            'parameters' => 'nullable|array',
            'return_type' => 'required|string|max:255',
            'enabled' => 'sometimes|boolean',
        ]);

        $validated['organization_id'] = Auth::user()->organization_id;

        $item = AITool::create($validated);
        return $this->ok($item->refresh(), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AITool::class, $id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'sometimes|string',
            'parameters' => 'nullable|array',
            'enabled' => 'sometimes|boolean',
        ]);

        $item->update($validated);
        return $this->ok($item);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AITool::class, $id);
        $item->delete();
        return $this->ok(null);
    }

    public function execute(Request $request, ToolService $tools, string $id): JsonResponse
    {
        $tool = $this->orgModel($request, AITool::class, $id);
        $validated = $request->validate(['arguments' => 'nullable|array']);

        return $this->ok($tools->execute($request->user(), $tool, $validated['arguments'] ?? []), 201);
    }

    public function executions(Request $request): JsonResponse
    {
        $request->validate(['tool_id' => 'nullable|uuid']);

        $query = AIToolExecution::with('tool')
            ->whereHas('tool', fn ($q) => $q->where('organization_id', $request->user()->organization_id));
        // An execution keeps its result, so it is as confidential as the source it read.
        $this->visible($query, $request, 'arguments->data_source');
        $this->applyValues($query, $request, ['tool_id']);

        return $this->page($request, $query->orderByDesc('created_at'), 'executions');
    }
}
