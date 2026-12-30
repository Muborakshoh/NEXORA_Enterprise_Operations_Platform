<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AnalyticsExport;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class AnalyticsExportController extends Controller
{
    use ParsesFilters;

    public function index(Request $request): JsonResponse
    {
        $query = AnalyticsExport::where('organization_id', $request->user()->organization_id);
        $this->applySearch($query, $request, ['name']);
        $this->applyValues($query, $request, ['type', 'format', 'status']);
        $this->applyDates($query, $request);

        return $this->page($request, $query->orderByDesc('created_at'), 'exports');
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AnalyticsExport::class, $id);
        return $this->ok($item);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:data,report,dashboard,custom',
            'format' => 'required|string|in:csv,excel,pdf,json,xml',
            'data_source' => 'required|string|max:255',
            'filters' => 'nullable|array',
            'columns' => 'nullable|array',
            'columns.*' => 'string|max:100',
        ]);

        $validated['organization_id'] = Auth::user()->organization_id;
        $validated['created_by'] = Auth::id();
        $validated['status'] = 'pending';

        $item = AnalyticsExport::create($validated);
        return $this->ok($item->refresh(), 201);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AnalyticsExport::class, $id);
        $item->delete();
        return $this->ok(null);
    }

    public function download(Request $request, string $id)
    {
        $export = $this->orgModel($request, AnalyticsExport::class, $id);
        abort_if($export->status !== 'completed' || ! $export->download_url, 409, 'The export is not ready yet.');
        return response()->download($export->download_url);
    }

    public function status(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AnalyticsExport::class, $id);
        return $this->ok($item);
    }
}
