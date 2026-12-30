<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\LeadController;
use App\Http\Controllers\Api\V1\DealController;
use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\TransactionCategoryController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\ProductCategoryController;
use App\Http\Controllers\Api\V1\WarehouseController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Controllers\Api\V1\StockMovementController;
use App\Http\Controllers\Api\V1\ServiceController;
use App\Http\Controllers\Api\V1\InfrastructureAlertController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\OverviewController;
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
foreach (['id', 'executionId'] as $parameter) {
    Route::pattern($parameter, '[0-9a-fA-F]{8}(-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}');
}

// Public routes
Route::prefix('v1')->group(function () {
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/auth/invitation', [InvitationController::class, 'preview'])->middleware('throttle:invitation');
    Route::post('/auth/accept-invitation', [InvitationController::class, 'accept'])->middleware('throttle:invitation');
});

// Protected routes. Every group states the permission it needs; module:x means
// x.view for reading and x.manage for changes. AccessControlTest enforces this.
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    // Own account and sessions: every signed-in user
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/user', [AuthController::class, 'user']);
    Route::patch('/auth/user', [AuthController::class, 'updateProfile']);
    Route::put('/auth/password', [AuthController::class, 'changePassword'])->middleware('throttle:password');
    // Shows only the modules that the user may see.
    Route::get('overview', [OverviewController::class, 'show']);
    Route::get('security/sessions', [SessionController::class, 'index']);
    Route::get('security/sessions/current', [SessionController::class, 'current']);
    Route::post('security/sessions/revoke-others', [SessionController::class, 'revokeOthers']);
    Route::get('security/sessions/{id}', [SessionController::class, 'show']);
    Route::post('security/sessions/{id}/revoke', [SessionController::class, 'revoke']);

    // Organization members
    Route::middleware('module:members')->group(function () {
        Route::get('organization/members', [MemberController::class, 'index']);
        Route::patch('organization/members/{id}', [MemberController::class, 'update']);
        Route::delete('organization/members/{id}', [MemberController::class, 'destroy']);
    });

    // Addresses of people who have not joined yet, so not for every member.
    Route::middleware('can:members.manage')->group(function () {
        Route::get('organization/invitations', [InvitationController::class, 'index']);
        Route::post('organization/invitations', [InvitationController::class, 'store']);
        Route::delete('organization/invitations/{id}', [InvitationController::class, 'destroy']);
    });

    Route::middleware('module:crm')->group(function () {
        Route::apiResource('customers', CustomerController::class)->parameter('customers', 'id');
        Route::apiResource('leads', LeadController::class)->parameter('leads', 'id');
        Route::post('leads/{id}/convert', [LeadController::class, 'convert']);
        Route::apiResource('deals', DealController::class)->parameter('deals', 'id');
    });

    Route::middleware('module:finance')->group(function () {
        Route::apiResource('accounts', AccountController::class)->parameter('accounts', 'id');
        Route::apiResource('transaction-categories', TransactionCategoryController::class)->parameter('transaction-categories', 'id');
        Route::apiResource('transactions', TransactionController::class)->parameter('transactions', 'id');
        Route::apiResource('invoices', InvoiceController::class)->parameter('invoices', 'id');
        Route::post('invoices/{id}/send', [InvoiceController::class, 'send']);
        Route::post('invoices/{id}/cancel', [InvoiceController::class, 'cancel']);
        Route::apiResource('payments', PaymentController::class)->parameter('payments', 'id')->only(['index', 'store', 'show']);
        Route::post('payments/{id}/refund', [PaymentController::class, 'refund']);
    });

    Route::middleware('module:inventory')->group(function () {
        Route::apiResource('product-categories', ProductCategoryController::class)->parameter('product-categories', 'id');
        Route::apiResource('products', ProductController::class)->parameter('products', 'id');
        Route::apiResource('warehouses', WarehouseController::class)->parameter('warehouses', 'id');
        Route::apiResource('suppliers', SupplierController::class)->parameter('suppliers', 'id');
        Route::apiResource('stock', StockController::class)->parameter('stock', 'id')->only(['index', 'show', 'update']);
        Route::apiResource('stock-movements', StockMovementController::class)->parameter('stock-movements', 'id')->only(['index', 'store', 'show']);
        Route::post('stock-transfers', [StockMovementController::class, 'transfer']);
    });

    Route::middleware('module:infrastructure')->group(function () {
        Route::apiResource('servers', ServerController::class)->parameter('servers', 'id');
        Route::apiResource('services', ServiceController::class)->parameter('services', 'id');
        Route::get('infrastructure-alerts', [InfrastructureAlertController::class, 'index']);
        Route::get('infrastructure-alerts/{id}', [InfrastructureAlertController::class, 'show']);
        Route::post('infrastructure-alerts/{id}/acknowledge', [InfrastructureAlertController::class, 'acknowledge']);
        Route::post('infrastructure-alerts/{id}/resolve', [InfrastructureAlertController::class, 'resolve']);
    });

    // Security
    Route::middleware('can:audit.view')->group(function () {
        Route::get('security/audit', [AuditLogController::class, 'index']);
        Route::get('security/audit/export', [AuditLogController::class, 'export'])->middleware('throttle:heavy');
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
        Route::post('analytics/aggregations/{id}/execute', [AggregationController::class, 'execute'])->middleware('throttle:heavy');
    });

    Route::middleware('module:analytics')->group(function () {
        Route::get('analytics/dashboards', [DashboardController::class, 'index']);
        Route::post('analytics/dashboards', [DashboardController::class, 'store']);
        Route::get('analytics/dashboards/{id}', [DashboardController::class, 'show']);
        Route::get('analytics/dashboards/{id}/data', [DashboardController::class, 'data']);
        Route::put('analytics/dashboards/{id}', [DashboardController::class, 'update']);
        Route::delete('analytics/dashboards/{id}', [DashboardController::class, 'destroy']);
        Route::post('analytics/dashboards/{id}/set-default', [DashboardController::class, 'setDefault']);
        Route::get('analytics/reports', [AnalyticsReportController::class, 'index']);
        Route::post('analytics/reports', [AnalyticsReportController::class, 'store']);
        Route::get('analytics/reports/{id}', [AnalyticsReportController::class, 'show']);
        Route::put('analytics/reports/{id}', [AnalyticsReportController::class, 'update']);
        Route::delete('analytics/reports/{id}', [AnalyticsReportController::class, 'destroy']);
        Route::post('analytics/reports/{id}/execute', [AnalyticsReportController::class, 'execute'])->middleware('throttle:heavy');
        Route::post('analytics/reports/{id}/toggle-schedule', [AnalyticsReportController::class, 'toggleSchedule']);
        Route::get('analytics/report-executions/{executionId}', [AnalyticsReportController::class, 'showExecution']);
        Route::get('analytics/report-executions/{executionId}/download', [AnalyticsReportController::class, 'downloadExecution']);
        Route::get('analytics/exports', [AnalyticsExportController::class, 'index']);
        Route::post('analytics/exports', [AnalyticsExportController::class, 'store'])->middleware('throttle:heavy');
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
        Route::post('ai/assistants/{id}/chat', [AIAssistantController::class, 'sendMessage'])->middleware('throttle:ai');
        Route::get('ai/conversations', [AIAssistantController::class, 'conversations']);
        Route::get('ai/conversations/{id}', [AIAssistantController::class, 'showConversation']);
        Route::post('ai/tools/{id}/execute', [AIToolController::class, 'execute'])->middleware('throttle:heavy');
        Route::post('ai/analytics/{id}/run', [AIAnalyticsController::class, 'run'])->middleware('throttle:ai');
    });

    Route::middleware('module:ai')->group(function () {
        Route::get('ai/assistants', [AIAssistantController::class, 'index']);
        Route::post('ai/assistants', [AIAssistantController::class, 'store']);
        Route::post('ai/provider-models', [AIAssistantController::class, 'models'])->middleware('throttle:ai');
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
        Route::post('ai/anomaly/detectors/{id}/run', [AIAnomalyController::class, 'detectorsRun'])->middleware('throttle:heavy');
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
        Route::post('ai/recommendations/refresh', [AIRecommendationController::class, 'refresh'])->middleware('throttle:ai');
        Route::get('ai/stats', [AIStatsController::class, 'show']);
    });
});
