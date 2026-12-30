<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AnalyticsAggregation;
use App\Models\AnalyticsDashboard;
use App\Models\AnalyticsExport;
use App\Models\AnalyticsReport;
use App\Services\Analytics\DataSourceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnalyticsStatsController extends Controller
{
    use ParsesFilters;

    public function show(Request $request, DataSourceRegistry $registry): JsonResponse
    {
        $orgId = $request->user()->organization_id;

        return $this->ok([
            'total_dashboards' => AnalyticsDashboard::where('organization_id', $orgId)->count(),
            'total_reports' => AnalyticsReport::where('organization_id', $orgId)->count(),
            'total_exports' => AnalyticsExport::where('organization_id', $orgId)->count(),
            'total_aggregations' => AnalyticsAggregation::where('organization_id', $orgId)->count(),
            'active_dashboards' => AnalyticsDashboard::where('organization_id', $orgId)->where('is_default', true)->count(),
            'scheduled_reports' => AnalyticsReport::where('organization_id', $orgId)->whereNotNull('schedule')->count(),
            'pending_exports' => AnalyticsExport::where('organization_id', $orgId)->where('status', 'pending')->count(),
            'data_sources_count' => count($registry->idsFor($request->user())),
        ]);
    }
}
