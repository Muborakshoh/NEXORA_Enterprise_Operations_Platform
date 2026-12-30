<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\HidesSources;
use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AnalyticsReport;
use App\Models\AnalyticsReportExecution;
use App\Services\Analytics\ReportService;
use App\Services\Analytics\TableWriter;
use Illuminate\Http\Request;
use App\Services\SecurityLogger;
use Illuminate\Http\JsonResponse;

class AnalyticsReportController extends Controller
{
    use HidesSources, ParsesFilters;

    /** Reports are downloaded from the platform; nothing is sent by e-mail. */
    private const NO_EMAIL = ['recipients.prohibited' => 'Sending reports by e-mail is not available. Download them from the Reports page.'];

    public function __construct(private readonly ReportService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = $this->visible(AnalyticsReport::where('organization_id', $request->user()->organization_id), $request)
            ->with(['executions' => fn ($q) => $q->latest()->limit(5)]);
        $this->applySearch($query, $request, ['name', 'description']);
        $this->applyValues($query, $request, ['type', 'data_source']);
        $scheduled = $this->flag($request, 'scheduled');
        if ($scheduled !== null) {
            $query->whereNull('schedule', not: $scheduled);
        }

        return $this->page($request, $query->orderByDesc('created_at'), 'reports');
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AnalyticsReport::class, $id);
        return $this->ok($item);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|string|in:custom,scheduled,on_demand,template',
            'data_source' => ['required', ...$this->readableSource($request)],
            'query' => 'present|array',
            'query.metrics' => 'nullable|array|max:10',
            'query.metrics.*' => 'string|max:100',
            'query.dimensions' => 'nullable|array',
            'query.filters' => 'nullable|array',
            'query.time_range' => 'nullable|array',
            'query.aggregation' => 'nullable|string',
            'query.time_granularity' => 'nullable|string',
            'schedule' => 'nullable|array',
            'schedule.frequency' => 'required_with:schedule|in:daily,weekly,monthly,quarterly,yearly',
            'schedule.enabled' => 'required_with:schedule|boolean',
            'schedule.day_of_week' => 'nullable|integer|between:0,6',
            'schedule.day_of_month' => 'nullable|integer|between:1,31',
            'schedule.time' => 'nullable|date_format:H:i',
            'schedule.timezone' => 'required_with:schedule|timezone',
            'format' => 'nullable|array',
            'format.*' => 'in:pdf,csv,excel,json',
            'recipients' => 'prohibited',
        ], self::NO_EMAIL);

        return $this->ok($this->service->create($request->user(), $validated)->refresh(), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AnalyticsReport::class, $id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'query' => 'sometimes|array',
            'query.metrics' => 'nullable|array|max:10',
            'query.metrics.*' => 'string|max:100',
            'query.dimensions' => 'nullable|array',
            'query.filters' => 'nullable|array',
            'query.time_range' => 'nullable|array',
            'query.aggregation' => 'nullable|string',
            'query.time_granularity' => 'nullable|string',
            'schedule' => 'nullable|array',
            'schedule.frequency' => 'required_with:schedule|in:daily,weekly,monthly,quarterly,yearly',
            'schedule.enabled' => 'required_with:schedule|boolean',
            'schedule.day_of_week' => 'nullable|integer|between:0,6',
            'schedule.day_of_month' => 'nullable|integer|between:1,31',
            'schedule.time' => 'nullable|date_format:H:i',
            'schedule.timezone' => 'required_with:schedule|timezone',
            'format' => 'nullable|array',
            'format.*' => 'in:pdf,csv,excel,json',
            'recipients' => 'prohibited',
        ], self::NO_EMAIL);

        return $this->ok($this->service->update($item, $validated));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AnalyticsReport::class, $id);
        $this->service->delete($item);
        return $this->ok(null);
    }

    public function execute(Request $request, string $id): JsonResponse
    {
        $report = $this->visibleModel($request, AnalyticsReport::class, $id);
        $validated = $request->validate(['format' => 'required|string|in:pdf,csv,excel,json']);

        return $this->ok($this->service->start($report, $validated['format']), 201);
    }

    public function toggleSchedule(Request $request, string $id): JsonResponse
    {
        $item = $this->visibleModel($request, AnalyticsReport::class, $id);
        $validated = $request->validate(['enabled' => 'required|boolean']);

        abort_if($item->schedule === null, 409, 'This report has no schedule.');

        $schedule = $item->schedule;
        $schedule['enabled'] = $validated['enabled'];

        return $this->ok($this->service->update($item, ['schedule' => $schedule]));
    }

    public function showExecution(Request $request, string $executionId): JsonResponse
    {
        return $this->ok($this->execution($request, $executionId));
    }

    public function downloadExecution(Request $request, string $executionId, TableWriter $files)
    {
        $execution = $this->execution($request, $executionId);
        abort_if($execution->status !== 'completed', 409, 'The report is not ready.');
        abort_unless($files->exists($execution->file_path), 410, 'The file is no longer available.');

        SecurityLogger::audit($request->user(), 'export', 'analytics_report', $execution->report->id, $execution->report->name, $request);

        return $files->download($execution->file_path, $execution->report->name);
    }

    private function execution(Request $request, string $id): AnalyticsReportExecution
    {
        return AnalyticsReportExecution::whereHas('report', fn ($q) => $this->visible(
            $q->where('organization_id', $request->user()->organization_id), $request,
        ))->findOrFail($id);
    }
}
