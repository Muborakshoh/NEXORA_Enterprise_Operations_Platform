<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\SecurityEventController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\SecurityRuleController;
use App\Http\Controllers\Api\V1\SecurityStatsController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\SuspiciousActivityController;
use App\Http\Controllers\Api\V1\ServerController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\AnalyticsReportController;
use App\Http\Controllers\Api\V1\AnalyticsExportController;
use App\Http\Controllers\Api\V1\AggregationController;
use App\Http\Controllers\Api\V1\DataSourceController;
use App\Http\Controllers\Api\V1\AnalyticsStatsController;
use App\Http\Controllers\Api\V1\AIAssistantController;
use App\Http\Controllers\Api\V1\AIToolController;
use App\Http\Controllers\Api\V1\AIAnalyticsController;
use App\Http\Controllers\Api\V1\AIAnomalyController;
use App\Http\Controllers\Api\V1\AIRecommendationController;
use App\Http\Controllers\Api\V1\AIStatsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Identifiers are UUIDs; anything else is a 404 rather than a database error.
foreach (['id', 'executionId', 'customer', 'transaction', 'product', 'server'] as $parameter) {
    Route::pattern($parameter, '[0-9a-fA-F]{8}(-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}');
}

// Public routes
Route::prefix('v1')->group(function () {
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
});

// Protected routes. Every group states the permission it needs; module:x means
// x.view for reading and x.manage for changes. AccessControlTest enforces this.
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    // Own account and sessions: every signed-in user
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/user', [AuthController::class, 'user']);
    Route::get('security/sessions', [SessionController::class, 'index']);
    Route::get('security/sessions/current', [SessionController::class, 'current']);
    Route::post('security/sessions/revoke-others', [SessionController::class, 'revokeOthers']);
    Route::get('security/sessions/{id}', [SessionController::class, 'show']);
    Route::post('security/sessions/{id}/revoke', [SessionController::class, 'revoke']);

    // Organization members
    Route::middleware('module:members')->group(function () {
        Route::get('organization/members', [MemberController::class, 'index']);
        Route::patch('organization/members/{id}', [MemberController::class, 'update']);
    });

    Route::middleware('module:crm')->group(function () {
        Route::apiResource('customers', CustomerController::class);
    });

    Route::middleware('module:finance')->group(function () {
        Route::apiResource('transactions', TransactionController::class);
    });

    Route::middleware('module:inventory')->group(function () {
        Route::apiResource('products', ProductController::class);
    });

    Route::middleware('module:infrastructure')->group(function () {
        Route::apiResource('servers', ServerController::class);
    });

    // Security
    Route::middleware('can:audit.view')->group(function () {
        Route::get('security/audit', [AuditLogController::class, 'index']);
        Route::get('security/audit/export', [AuditLogController::class, 'export']);
        Route::get('security/audit/{id}', [AuditLogController::class, 'show']);
    });

    Route::middleware('module:security')->group(function () {
        Route::get('security/events', [SecurityEventController::class, 'index']);
        Route::get('security/events/{id}', [SecurityEventController::class, 'show']);
        Route::post('security/events/{id}/acknowledge', [SecurityEventController::class, 'acknowledge']);
        Route::post('security/events/{id}/resolve', [SecurityEventController::class, 'resolve']);
        Route::post('security/events/{id}/false-positive', [SecurityEventController::class, 'markFalsePositive']);
        Route::get('security/suspicious', [SuspiciousActivityController::class, 'index']);
        Route::get('security/suspicious/{id}', [SuspiciousActivityController::class, 'show']);
        Route::post('security/suspicious/{id}/investigate', [SuspiciousActivityController::class, 'investigate']);
        Route::post('security/suspicious/{id}/confirm', [SuspiciousActivityController::class, 'confirm']);
        Route::post('security/suspicious/{id}/false-positive', [SuspiciousActivityController::class, 'markFalsePositive']);
        Route::post('security/suspicious/{id}/resolve', [SuspiciousActivityController::class, 'resolve']);
        Route::get('security/stats', [SecurityStatsController::class, 'show']);
        Route::get('security/rules', [SecurityRuleController::class, 'index']);
        Route::post('security/rules', [SecurityRuleController::class, 'store']);
        Route::get('security/rules/{id}', [SecurityRuleController::class, 'show']);
        Route::put('security/rules/{id}', [SecurityRuleController::class, 'update']);
        Route::delete('security/rules/{id}', [SecurityRuleController::class, 'destroy']);
        Route::post('security/rules/{id}/toggle', [SecurityRuleController::class, 'toggle']);
    });

    // Analytics. Running an aggregation is a POST, but only reads.
    Route::middleware('can:analytics.view')->group(function () {
        Route::post('analytics/aggregations/{id}/execute', [AggregationController::class, 'execute']);
    });

    Route::middleware('module:analytics')->group(function () {
        Route::get('analytics/dashboards', [DashboardController::class, 'index']);
        Route::post('analytics/dashboards', [DashboardController::class, 'store']);
        Route::get('analytics/dashboards/{id}', [DashboardController::class, 'show']);
        Route::put('analytics/dashboards/{id}', [DashboardController::class, 'update']);
        Route::delete('analytics/dashboards/{id}', [DashboardController::class, 'destroy']);
        Route::post('analytics/dashboards/{id}/set-default', [DashboardController::class, 'setDefault']);
        Route::get('analytics/reports', [AnalyticsReportController::class, 'index']);
        Route::post('analytics/reports', [AnalyticsReportController::class, 'store']);
        Route::get('analytics/reports/{id}', [AnalyticsReportController::class, 'show']);
        Route::put('analytics/reports/{id}', [AnalyticsReportController::class, 'update']);
        Route::delete('analytics/reports/{id}', [AnalyticsReportController::class, 'destroy']);
        Route::post('analytics/reports/{id}/execute', [AnalyticsReportController::class, 'execute']);
        Route::post('analytics/reports/{id}/toggle-schedule', [AnalyticsReportController::class, 'toggleSchedule']);
        Route::get('analytics/report-executions/{executionId}', [AnalyticsReportController::class, 'showExecution']);
        Route::get('analytics/exports', [AnalyticsExportController::class, 'index']);
        Route::post('analytics/exports', [AnalyticsExportController::class, 'store']);
        Route::get('analytics/exports/{id}', [AnalyticsExportController::class, 'show']);
        Route::delete('analytics/exports/{id}', [AnalyticsExportController::class, 'destroy']);
        Route::get('analytics/exports/{id}/download', [AnalyticsExportController::class, 'download']);
        Route::get('analytics/exports/{id}/status', [AnalyticsExportController::class, 'status']);
        Route::get('analytics/aggregations', [AggregationController::class, 'index']);
        Route::post('analytics/aggregations', [AggregationController::class, 'store']);
        Route::get('analytics/aggregations/{id}', [AggregationController::class, 'show']);
        Route::put('analytics/aggregations/{id}', [AggregationController::class, 'update']);
        Route::delete('analytics/aggregations/{id}', [AggregationController::class, 'destroy']);
        Route::get('analytics/aggregations/{id}/results', [AggregationController::class, 'results']);
        Route::get('analytics/data-sources', [DataSourceController::class, 'index']);
        Route::get('analytics/data-sources/{id}', [DataSourceController::class, 'show'])->where('id', '[a-z_]+');
        Route::get('analytics/data-sources/{id}/schema', [DataSourceController::class, 'schema'])->where('id', '[a-z_]+');
        Route::get('analytics/stats', [AnalyticsStatsController::class, 'show']);
    });

    // AI: using what admins have configured
    Route::middleware('can:ai.use')->group(function () {
        Route::post('ai/assistants/{id}/chat', [AIAssistantController::class, 'sendMessage']);
        Route::get('ai/conversations', [AIAssistantController::class, 'conversations']);
        Route::get('ai/conversations/{id}', [AIAssistantController::class, 'showConversation']);
        Route::post('ai/tools/{id}/execute', [AIToolController::class, 'execute']);
        Route::post('ai/analytics/{id}/run', [AIAnalyticsController::class, 'run']);
    });

    Route::middleware('module:ai')->group(function () {
        Route::get('ai/assistants', [AIAssistantController::class, 'index']);
        Route::post('ai/assistants', [AIAssistantController::class, 'store']);
        Route::get('ai/assistants/{id}', [AIAssistantController::class, 'show']);
        Route::put('ai/assistants/{id}', [AIAssistantController::class, 'update']);
        Route::delete('ai/assistants/{id}', [AIAssistantController::class, 'destroy']);
        Route::get('ai/tools', [AIToolController::class, 'index']);
        Route::post('ai/tools', [AIToolController::class, 'store']);
        Route::get('ai/tools/{id}', [AIToolController::class, 'show']);
        Route::put('ai/tools/{id}', [AIToolController::class, 'update']);
        Route::delete('ai/tools/{id}', [AIToolController::class, 'destroy']);
        Route::get('ai/tools/executions', [AIToolController::class, 'executions']);
        Route::get('ai/analytics', [AIAnalyticsController::class, 'index']);
        Route::post('ai/analytics', [AIAnalyticsController::class, 'store']);
        Route::get('ai/analytics/{id}', [AIAnalyticsController::class, 'show']);
        Route::put('ai/analytics/{id}', [AIAnalyticsController::class, 'update']);
        Route::delete('ai/analytics/{id}', [AIAnalyticsController::class, 'destroy']);
        Route::get('ai/analytics/{id}/results', [AIAnalyticsController::class, 'results']);
        Route::post('ai/analytics/{id}/toggle-schedule', [AIAnalyticsController::class, 'toggleSchedule']);
        Route::get('ai/anomaly/detectors', [AIAnomalyController::class, 'detectorsIndex']);
        Route::post('ai/anomaly/detectors', [AIAnomalyController::class, 'detectorsStore']);
        Route::get('ai/anomaly/detectors/{id}', [AIAnomalyController::class, 'detectorsShow']);
        Route::put('ai/anomaly/detectors/{id}', [AIAnomalyController::class, 'detectorsUpdate']);
        Route::delete('ai/anomaly/detectors/{id}', [AIAnomalyController::class, 'detectorsDestroy']);
        Route::post('ai/anomaly/detectors/{id}/toggle', [AIAnomalyController::class, 'detectorsToggle']);
        Route::get('ai/anomaly/anomalies', [AIAnomalyController::class, 'anomaliesIndex']);
        Route::get('ai/anomaly/anomalies/{id}', [AIAnomalyController::class, 'anomaliesShow']);
        Route::post('ai/anomaly/anomalies/{id}/status', [AIAnomalyController::class, 'anomaliesUpdateStatus']);
        Route::post('ai/anomaly/anomalies/{id}/resolve', [AIAnomalyController::class, 'anomaliesResolve']);
        Route::get('ai/recommendations', [AIRecommendationController::class, 'index']);
        Route::get('ai/recommendations/{id}', [AIRecommendationController::class, 'show']);
        Route::post('ai/recommendations/{id}/accept', [AIRecommendationController::class, 'accept']);
        Route::post('ai/recommendations/{id}/reject', [AIRecommendationController::class, 'reject']);
        Route::post('ai/recommendations/{id}/implement', [AIRecommendationController::class, 'implement']);
        Route::post('ai/recommendations/refresh', [AIRecommendationController::class, 'refresh']);
        Route::get('ai/stats', [AIStatsController::class, 'show']);
    });
});
