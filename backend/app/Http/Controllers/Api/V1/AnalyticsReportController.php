<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AnalyticsReport;
use App\Models\AnalyticsReportExecution;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class AnalyticsReportController extends Controller
{
    use ParsesFilters;

    public function index(Request $request): JsonResponse
    {
        $query = AnalyticsReport::where('organization_id', $request->user()->organization_id);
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
        $item = $this->orgModel($request, AnalyticsReport::class, $id);
        return $this->ok($item);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|string|in:custom,scheduled,on_demand,template',
            'data_source' => 'required|string|max:255',
            'query' => 'required|array',
            'schedule' => 'nullable|array',
            'schedule.frequency' => 'required_with:schedule|in:daily,weekly,monthly,quarterly,yearly',
            'schedule.enabled' => 'required_with:schedule|boolean',
            'schedule.day_of_week' => 'nullable|integer|between:0,6',
            'schedule.day_of_month' => 'nullable|integer|between:1,31',
            'schedule.time' => 'nullable|date_format:H:i',
            'schedule.timezone' => 'required_with:schedule|timezone',
            'format' => 'nullable|array',
            'format.*' => 'in:pdf,csv,excel,json',
            'recipients' => 'nullable|array',
            'recipients.*' => 'email',
        ]);

        $validated['organization_id'] = Auth::user()->organization_id;
        $validated['created_by'] = Auth::id();

        $item = AnalyticsReport::create($validated);
        return $this->ok($item->refresh(), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AnalyticsReport::class, $id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'query' => 'sometimes|required|array',
            'schedule' => 'nullable|array',
            'schedule.frequency' => 'required_with:schedule|in:daily,weekly,monthly,quarterly,yearly',
            'schedule.enabled' => 'required_with:schedule|boolean',
            'schedule.day_of_week' => 'nullable|integer|between:0,6',
            'schedule.day_of_month' => 'nullable|integer|between:1,31',
            'schedule.time' => 'nullable|date_format:H:i',
            'schedule.timezone' => 'required_with:schedule|timezone',
            'format' => 'nullable|array',
            'format.*' => 'in:pdf,csv,excel,json',
            'recipients' => 'nullable|array',
            'recipients.*' => 'email',
        ]);

        $item->update($validated);
        return $this->ok($item);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AnalyticsReport::class, $id);
        $item->delete();
        return $this->ok(null);
    }

    public function execute(Request $request, string $id): JsonResponse
    {
        $report = $this->orgModel($request, AnalyticsReport::class, $id);
        $validated = $request->validate(['format' => 'required|string|in:pdf,csv,excel,json']);

        $execution = AnalyticsReportExecution::create([
            'report_id' => $report->id,
            'format' => $validated['format'],
            'status' => 'pending',
        ]);

        return $this->ok($execution->refresh(), 201);
    }

    public function toggleSchedule(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AnalyticsReport::class, $id);
        $validated = $request->validate(['enabled' => 'required|boolean']);

        abort_if($item->schedule === null, 409, 'This report has no schedule.');

        $schedule = $item->schedule;
        $schedule['enabled'] = $validated['enabled'];
        $item->update(['schedule' => $schedule]);

        return $this->ok($item);
    }

    public function showExecution(Request $request, string $executionId): JsonResponse
    {
        $execution = AnalyticsReportExecution::whereHas('report', fn ($q) => $q->where('organization_id', $request->user()->organization_id))
            ->findOrFail($executionId);
        return $this->ok($execution);
    }
}
