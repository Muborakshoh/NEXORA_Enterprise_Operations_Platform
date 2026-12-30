<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\HidesSources;
use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AnalyticsExport;
use App\Services\Analytics\ExportService;
use App\Services\Analytics\TableWriter;
use Illuminate\Http\Request;
use App\Services\SecurityLogger;
use Illuminate\Http\JsonResponse;

class AnalyticsExportController extends Controller
{
    use HidesSources, ParsesFilters;

    public function __construct(private readonly ExportService $exports) {}

    public function index(Request $request): JsonResponse
    {
        $query = $this->visible(AnalyticsExport::where('organization_id', $request->user()->organization_id), $request);
        $this->applySearch($query, $request, ['name']);
        $this->applyValues($query, $request, ['type', 'format', 'status']);
        $this->applyDates($query, $request);

        return $this->page($request, $query->orderByDesc('created_at'), 'exports');
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AnalyticsExport::class, $id);
        return $this->ok($item);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:data',
            'format' => 'required|string|in:csv,excel,pdf,json,xml',
            'data_source' => ['required', ...$this->readableSource($request)],
            'filters' => 'nullable|array',
            'columns' => 'nullable|array',
            'columns.*' => 'string|max:100',
        ]);

        return $this->ok($this->exports->start($request->user(), $validated), 201);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AnalyticsExport::class, $id);
        $this->exports->delete($item);
        return $this->ok(null);
    }

    public function download(Request $request, string $id, TableWriter $files)
    {
        $export = $this->visibleModel($request, AnalyticsExport::class, $id);
        abort_if($export->status !== 'completed', 409, 'The export is not ready.');
        abort_unless($files->exists($export->file_path), 410, 'The file is no longer available.');

        SecurityLogger::audit($request->user(), 'export', 'analytics_export', $export->id, $export->name, $request);

        return $files->download($export->file_path, $export->name);
    }

    public function status(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AnalyticsExport::class, $id);
        return $this->ok($item);
    }
}
