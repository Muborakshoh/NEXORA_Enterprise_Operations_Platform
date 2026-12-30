<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AIAnalytics;
use App\Models\AIAnomaly;
use App\Models\AIAnomalyDetector;
use App\Models\AIAssistant;
use App\Models\AIConversation;
use App\Models\AIRecommendation;
use App\Models\AITool;
use App\Models\AIToolExecution;
use App\Models\Account;
use App\Models\AnalyticsAggregation;
use App\Models\AnalyticsDashboard;
use App\Models\AnalyticsExport;
use App\Models\AnalyticsReport;
use App\Models\AnalyticsReportExecution;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\InfrastructureAlert;
use App\Models\Invitation;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SecurityEvent;
use App\Models\SecurityRule;
use App\Models\Server;
use App\Models\Service;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SuspiciousActivity;
use App\Models\Transaction;
use App\Models\TransactionCategory;
use App\Models\User;
use App\Models\UserSession;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Tenant isolation and roles, checked against the real route table. */
class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    /** Routes open to any signed-in user, because they only touch the user's own account. */
    private const OWN_ACCOUNT = ['api/v1/auth/', 'api/v1/security/sessions'];

    /** Answers only with the modules that the user may see (OverviewTest). */
    private const FILTERS_ITSELF = ['api/v1/overview'];

    /** The catalogue of data sources is part of the application, not of an organization. */
    private const NOT_TENANT_DATA = ['api/v1/analytics/data-sources/'];

    /**
     * One record of every kind that is reachable by identifier.
     *
     * @return array<string, string> URI prefix => identifier
     */
    private function records(User $user): array
    {
        $org = ['organization_id' => $user->organization_id];

        $customer = Customer::create($org + ['name' => 'C', 'email' => 'c@example.test', 'created_by' => $user->id]);
        $account = Account::create($org + ['name' => 'Main', 'type' => 'bank', 'currency' => 'USD', 'balance' => 10, 'created_by' => $user->id]);
        $transaction = new Transaction;
        $transaction->forceFill($org + [
            'account_id' => $account->id, 'type' => 'income', 'amount' => 5, 'currency' => 'USD',
            'description' => 'T', 'date' => '2026-01-01', 'status' => 'completed', 'created_by' => $user->id,
        ])->save();
        $product = Product::create($org + ['sku' => 'SKU-1', 'name' => 'P', 'cost_price' => 1, 'selling_price' => 2, 'created_by' => $user->id]);
        $server = Server::create($org + [
            'name' => 'S', 'hostname' => 's', 'ip_address' => '192.0.2.1', 'os' => 'Linux', 'os_version' => '1',
            'provider' => 'other', 'specs' => ['cpu_cores' => 1],
        ]);

        $lead = Lead::create($org + [
            'title' => 'L', 'source' => 'website', 'contact_name' => 'N', 'contact_email' => 'l@example.test', 'created_by' => $user->id,
        ]);
        $deal = Deal::create($org + [
            'customer_id' => $customer->id, 'title' => 'D', 'amount' => 1, 'owner_id' => $user->id, 'created_by' => $user->id,
        ]);
        $category = TransactionCategory::create($org + ['name' => 'C', 'type' => 'income']);
        $invoice = Invoice::create($org + [
            'invoice_number' => 'INV-1', 'customer_id' => $customer->id, 'status' => 'sent', 'items' => [], 'subtotal' => 5, 'total' => 5,
            'issue_date' => '2026-01-01', 'due_date' => '2026-01-02', 'created_by' => $user->id,
        ]);
        $payment = Payment::create($org + [
            'invoice_id' => $invoice->id, 'customer_id' => $customer->id, 'amount' => 1, 'method' => 'cash', 'paid_at' => now(), 'created_by' => $user->id,
        ]);
        $productCategory = ProductCategory::create($org + ['name' => 'C']);
        $warehouse = Warehouse::create($org + ['name' => 'W', 'code' => 'W']);
        $supplier = Supplier::create($org + ['name' => 'S', 'email' => 's@example.test', 'created_by' => $user->id]);
        $stock = Stock::create($org + ['product_id' => $product->id, 'warehouse_id' => $warehouse->id]);
        $movement = StockMovement::create($org + [
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'type' => 'purchase', 'quantity' => 1, 'performed_by' => $user->id,
        ]);
        $service = Service::create($org + ['server_id' => $server->id, 'name' => 'S', 'type' => 'web']);
        $alert = InfrastructureAlert::create($org + [
            'type' => 'custom', 'severity' => 'info', 'title' => 'A', 'description' => 'A', 'resource_type' => 'server', 'resource_id' => $server->id,
        ]);
        $invitation = Invitation::create($org + [
            'email' => 'new@example.test', 'role' => 'viewer', 'token_hash' => hash('sha256', $user->id), 'expires_at' => now()->addDay(),
        ]);

        $event = SecurityEvent::create($org + [
            'type' => 'login_failed', 'severity' => 'high', 'title' => 'E', 'description' => 'E',
            'source' => 'authentication', 'ip_address' => '192.0.2.1', 'user_agent' => 'x', 'status' => 'active',
        ]);
        $suspicious = SuspiciousActivity::create($org + [
            'type' => 'brute_force', 'confidence' => 90, 'title' => 'S', 'description' => 'S',
            'ip_address' => '192.0.2.1', 'indicators' => [], 'status' => 'detected',
        ]);
        $rule = SecurityRule::create($org + ['name' => 'R', 'description' => 'R', 'type' => 'detection', 'conditions' => [], 'actions' => []]);
        $audit = AuditLog::create($org + [
            'user_id' => $user->id, 'action' => 'create', 'resource_type' => 'x', 'ip_address' => '192.0.2.1', 'user_agent' => 'x',
        ]);
        $session = UserSession::create($org + [
            'user_id' => $user->id, 'ip_address' => '192.0.2.1', 'user_agent' => 'x', 'device_type' => 'desktop',
            'browser' => 'x', 'os' => 'x', 'last_active_at' => now(), 'expires_at' => now()->addHour(),
        ]);

        $dashboard = AnalyticsDashboard::create($org + ['name' => 'D', 'widgets' => []]);
        $aggregation = AnalyticsAggregation::create($org + [
            'name' => 'A', 'data_source' => 'transactions', 'metric' => 'amount', 'aggregation_type' => 'sum',
        ]);
        $report = AnalyticsReport::create($org + ['name' => 'R', 'type' => 'custom', 'data_source' => 'transactions', 'query' => []]);
        $reportExecution = AnalyticsReportExecution::create(['report_id' => $report->id, 'format' => 'csv', 'status' => 'pending']);
        $export = AnalyticsExport::create($org + ['name' => 'X', 'type' => 'data', 'format' => 'csv', 'data_source' => 'transactions']);

        $assistant = AIAssistant::create($org + ['name' => 'A', 'model' => 'm', 'api_key' => 'secret-key-'.$user->id]);
        $conversation = AIConversation::create(['assistant_id' => $assistant->id, 'user_id' => $user->id, 'title' => 'T']);
        $tool = AITool::create($org + ['name' => 'T', 'description' => 'T', 'category' => 'x', 'return_type' => 'string']);
        AIToolExecution::create(['tool_id' => $tool->id, 'tool_name' => 'T', 'execution_time_ms' => 1, 'created_at' => now()]);
        $analytics = AIAnalytics::create($org + ['name' => 'A', 'type' => 'trend', 'data_source' => 'transactions']);
        $detector = AIAnomalyDetector::create($org + ['name' => 'D', 'data_source' => 'x', 'metric' => 'x', 'algorithm' => 'ml']);
        $anomaly = AIAnomaly::create([
            'detector_id' => $detector->id, 'timestamp' => now(), 'value' => 2, 'expected_value' => 1,
            'deviation' => 1, 'severity' => 'high', 'status' => 'detected', 'created_at' => now(),
        ]);
        $recommendation = AIRecommendation::create($org + [
            'type' => 'security', 'category' => 'security', 'title' => 'R', 'description' => 'R', 'impact' => 'low', 'source' => 'x',
        ]);

        return [
            'api/v1/customers/' => $customer->id,
            'api/v1/leads/' => $lead->id,
            'api/v1/deals/' => $deal->id,
            'api/v1/accounts/' => $account->id,
            'api/v1/transaction-categories/' => $category->id,
            'api/v1/invoices/' => $invoice->id,
            'api/v1/payments/' => $payment->id,
            'api/v1/product-categories/' => $productCategory->id,
            'api/v1/warehouses/' => $warehouse->id,
            'api/v1/suppliers/' => $supplier->id,
            'api/v1/stock/' => $stock->id,
            'api/v1/stock-movements/' => $movement->id,
            'api/v1/services/' => $service->id,
            'api/v1/infrastructure-alerts/' => $alert->id,
            'api/v1/organization/invitations/' => $invitation->id,
            'api/v1/transactions/' => $transaction->id,
            'api/v1/products/' => $product->id,
            'api/v1/servers/' => $server->id,
            'api/v1/organization/members/' => $user->id,
            'api/v1/security/events/' => $event->id,
            'api/v1/security/suspicious/' => $suspicious->id,
            'api/v1/security/rules/' => $rule->id,
            'api/v1/security/audit/' => $audit->id,
            'api/v1/security/sessions/' => $session->id,
            'api/v1/analytics/dashboards/' => $dashboard->id,
            'api/v1/analytics/aggregations/' => $aggregation->id,
            'api/v1/analytics/reports/' => $report->id,
            'api/v1/analytics/report-executions/' => $reportExecution->id,
            'api/v1/analytics/exports/' => $export->id,
            'api/v1/ai/assistants/' => $assistant->id,
            'api/v1/ai/conversations/' => $conversation->id,
            'api/v1/ai/tools/' => $tool->id,
            'api/v1/ai/analytics/' => $analytics->id,
            'api/v1/ai/anomaly/detectors/' => $detector->id,
            'api/v1/ai/anomaly/anomalies/' => $anomaly->id,
            'api/v1/ai/recommendations/' => $recommendation->id,
        ];
    }

    /** @return list<RegisteredRoute> */
    private function protectedRoutes(): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn (RegisteredRoute $r) => Str::startsWith($r->uri(), 'api/')
                && ! in_array($r->uri(), ['api/v1/auth/login', 'api/v1/auth/register', 'api/v1/auth/invitation', 'api/v1/auth/accept-invitation'], true),
        ));
    }

    /** @return array<string, array{method: string, uri: string}> requests that address one record */
    private function recordRequests(array $records): array
    {
        $requests = [];
        foreach ($this->protectedRoutes() as $route) {
            if (! str_contains($route->uri(), '{') || Str::startsWith($route->uri(), self::NOT_TENANT_DATA)) {
                continue;
            }

            $prefix = Str::before($route->uri(), '{');
            $this->assertArrayHasKey($prefix, $records, "Add a record for {$route->uri()} to records().");

            $method = $route->methods()[0];
            $requests["$method {$route->uri()}"] = [
                'method' => $method,
                'uri' => '/'.preg_replace('/\{\w+\}/', $records[$prefix], $route->uri()),
            ];
        }

        return $requests;
    }

    /** A valid body for every route at once, so that validation does not answer before the lookup. */
    private const BODY = [
        'enabled' => true, 'format' => 'csv', 'message' => 'hi', 'status' => 'confirmed', 'role' => 'viewer',
        'name' => 'Changed by another tenant',
    ];

    /** Every row of every table except the bookkeeping of the request itself. */
    private function snapshot(): array
    {
        $tables = array_diff(
            array_column(DB::select("select tablename from pg_tables where schemaname = 'public'"), 'tablename'),
            ['migrations', 'personal_access_tokens'],
        );

        return collect($tables)->mapWithKeys(fn ($t) => [
            $t => DB::table($t)->get()->map(fn ($row) => json_encode($row))->sort()->values()->all(),
        ])->all();
    }

    public function test_every_route_requires_authentication(): void
    {
        $id = (string) Str::uuid();

        foreach ($this->protectedRoutes() as $route) {
            $uri = '/'.preg_replace('/\{\w+\}/', str_contains($route->uri(), 'data-sources') ? 'transactions' : $id, $route->uri());
            $this->assertSame(401, $this->json($route->methods()[0], $uri)->status(), $route->uri());
        }
    }

    public function test_every_route_states_a_permission(): void
    {
        foreach ($this->protectedRoutes() as $route) {
            if (Str::startsWith($route->uri(), [...self::OWN_ACCOUNT, ...self::FILTERS_ITSELF])) {
                continue;
            }

            $this->assertNotEmpty(
                array_filter($route->gatherMiddleware(), fn ($m) => Str::startsWith($m, ['can:', 'module:'])),
                "{$route->uri()} has no permission.",
            );
        }
    }

    public function test_records_of_another_organization_do_not_exist_for_an_owner(): void
    {
        $requests = $this->recordRequests($this->records($this->createUser($this->createOrganization('Org B'))));
        Sanctum::actingAs($this->createUser($this->createOrganization('Org A')));
        $before = $this->snapshot();

        $this->assertGreaterThan(60, count($requests));
        foreach ($requests as $name => $request) {
            $this->assertSame(404, $this->json($request['method'], $request['uri'], self::BODY)->status(), $name);
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_an_owner_can_read_every_kind_of_own_record(): void
    {
        $owner = $this->createUser();
        $requests = $this->recordRequests($this->records($owner));
        Sanctum::actingAs($owner);

        foreach ($requests as $name => $request) {
            // A pending export has nothing to download.
            if ($request['method'] === 'GET' && ! str_ends_with($request['uri'], '/download')) {
                $this->assertSame(200, $this->getJson($request['uri'])->status(), $name);
            }
        }
    }

    public function test_lists_and_totals_do_not_include_another_organization(): void
    {
        $foreign = $this->records($this->createUser($this->createOrganization('Org B')));
        Sanctum::actingAs($this->createUser($this->createOrganization('Org A')));

        $checked = 0;
        foreach ($this->protectedRoutes() as $route) {
            if ($route->methods()[0] !== 'GET' || str_contains($route->uri(), '{') || str_ends_with($route->uri(), 'sessions/current')) {
                continue;
            }

            $response = $this->get('/'.$route->uri(), ['Accept' => 'application/json'])->assertOk();
            $content = $response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse
                ? $response->streamedContent()
                : $response->getContent();

            foreach ($foreign as $id) {
                $this->assertStringNotContainsString($id, $content, $route->uri());
            }
            $checked++;
        }
        $this->assertGreaterThan(20, $checked);

        $this->getJson('/api/v1/ai/anomaly/anomalies')->assertJsonPath('data.summary.total', 0);
        $this->getJson('/api/v1/ai/tools/executions')->assertOk()->assertJsonCount(0, 'data.executions');
    }

    public function test_client_supplied_organization_is_ignored(): void
    {
        $other = $this->createOrganization('Org B');
        $user = $this->createUser();
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/customers', [
            'name' => 'C', 'email' => 'c@example.test', 'organization_id' => $other->id,
        ])->assertCreated()->json('data.id');
        $this->putJson("/api/v1/customers/$id", ['organization_id' => $other->id])->assertOk();

        $this->assertSame($user->organization_id, Customer::findOrFail($id)->organization_id);
    }

    public function test_viewer_reads_business_data_and_changes_nothing(): void
    {
        $organization = $this->createOrganization();
        $requests = $this->recordRequests($this->records($this->createUser($organization)));
        Sanctum::actingAs($this->createUser($organization, Role::Viewer));
        $before = $this->snapshot();

        foreach ($requests as $name => $request) {
            if (str_contains($name, '/security/sessions/') || str_ends_with($name, 'aggregations/{id}/execute')) {
                continue; // own sessions; running an aggregation only reads
            }
            if ($request['method'] !== 'GET') {
                $this->assertSame(403, $this->json($request['method'], $request['uri'], self::BODY)->status(), $name);
            }
        }

        $this->assertSame($before, $this->snapshot());
        $this->getJson('/api/v1/customers')->assertOk();
        $this->postJson('/api/v1/customers', ['name' => 'C', 'email' => 'c@example.test'])->assertForbidden();
    }

    public function test_member_works_with_business_data_but_not_with_security_or_ai_settings(): void
    {
        Sanctum::actingAs($this->createUser(role: Role::Member));

        $this->postJson('/api/v1/customers', ['name' => 'C', 'email' => 'c@example.test'])->assertCreated();
        $this->getJson('/api/v1/ai/conversations')->assertOk();

        $this->postJson('/api/v1/ai/assistants', ['name' => 'A', 'model' => 'm'])->assertForbidden();
        foreach (['security/events', 'security/audit', 'security/audit/export', 'security/rules', 'security/stats'] as $uri) {
            $this->getJson("/api/v1/$uri")->assertForbidden();
        }
    }

    public function test_analytics_does_not_reveal_security_data_to_members(): void
    {
        $organization = $this->createOrganization();
        $spec = ['name' => 'A', 'data_source' => 'audit_logs', 'metric' => 'id', 'aggregation_type' => 'count'];

        Sanctum::actingAs($this->createUser($organization));
        $id = $this->postJson('/api/v1/analytics/aggregations', $spec)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/analytics/aggregations/$id/execute")->assertOk();

        Sanctum::actingAs($this->createUser($organization, Role::Member));
        $this->postJson('/api/v1/analytics/aggregations', $spec)->assertJsonValidationErrors('data_source');
        $this->postJson("/api/v1/analytics/aggregations/$id/execute")->assertForbidden();
        $this->getJson("/api/v1/analytics/aggregations/$id/results")->assertForbidden();
        $sources = array_column($this->getJson('/api/v1/analytics/data-sources')->json('data.data_sources'), 'id');
        $this->assertContains('transactions', $sources);
        $this->assertSame([], array_intersect($sources, ['audit_logs', 'security_events', 'suspicious_activities']));
        $this->getJson('/api/v1/analytics/data-sources/audit_logs')->assertNotFound();
    }

    public function test_user_without_a_role_has_no_access(): void
    {
        Sanctum::actingAs($this->createUser(role: null));

        $this->getJson('/api/v1/auth/user')->assertOk()->assertJsonPath('data.permissions', []);
        $this->getJson('/api/v1/customers')->assertForbidden();
    }

    public function test_role_changes_follow_the_hierarchy(): void
    {
        $organization = $this->createOrganization();
        $owner = $this->createUser($organization);
        $admin = $this->createUser($organization, Role::Admin);
        $member = $this->createUser($organization, Role::Member);
        $change = fn (User $as, User $target, string $role) => tap(null, fn () => Sanctum::actingAs($as))
            ?? $this->patchJson("/api/v1/organization/members/{$target->id}", ['role' => $role]);

        // Nobody raises or lowers themselves, not even an owner.
        $change($member, $member, 'owner')->assertForbidden();
        $change($admin, $admin, 'owner')->assertForbidden();
        $change($owner, $owner, 'viewer')->assertForbidden();

        // An admin manages members, but neither creates nor touches admins and owners.
        $change($admin, $member, 'viewer')->assertOk()->assertJsonPath('data.role', 'viewer');
        $change($admin, $member, 'admin')->assertForbidden();
        $change($admin, $owner, 'viewer')->assertForbidden();

        $change($owner, $member, 'root')->assertUnprocessable();
        $change($owner, $admin, 'member')->assertOk();
        // Effective at once.
        $change($admin, $member, 'member')->assertForbidden();

        $this->assertSame(Role::Owner, $owner->role());
        $log = AuditLog::where('resource_type', 'membership')->where('resource_id', $admin->id)->sole();
        $this->assertSame(['from' => 'admin', 'to' => 'member'], $log->metadata['role']);
    }

    public function test_conversations_are_private_and_bound_to_their_assistant(): void
    {
        $organization = $this->createOrganization();
        $owner = $this->createUser($organization);
        $records = $this->records($owner);
        $chat = fn () => $this->postJson("/api/v1/ai/assistants/{$records['api/v1/ai/assistants/']}/chat", [
            'message' => 'hi', 'conversation_id' => $records['api/v1/ai/conversations/'],
        ]);

        Sanctum::actingAs($this->createUser($organization));
        $this->getJson('/api/v1/ai/conversations/'.$records['api/v1/ai/conversations/'])->assertNotFound();
        $chat()->assertNotFound();
    }

    public function test_provider_keys_are_encrypted_and_never_returned(): void
    {
        Sanctum::actingAs($this->createUser());

        $created = $this->postJson('/api/v1/ai/assistants', [
            'name' => 'A', 'model' => 'm', 'provider' => 'groq', 'api_key' => 'gsk_very_secret',
        ])->assertCreated();
        $id = $created->json('data.id');

        $this->assertTrue($created->json('data.has_api_key'));
        foreach ([$created, $this->getJson('/api/v1/ai/assistants'), $this->getJson("/api/v1/ai/assistants/$id")] as $response) {
            $this->assertStringNotContainsString('gsk_very_secret', $response->getContent());
        }
        $this->assertStringNotContainsString('gsk_very_secret', DB::table('ai_assistants')->value('api_key'));
        $this->assertSame('gsk_very_secret', AIAssistant::sole()->api_key);
        $this->assertStringNotContainsString('gsk_very_secret', AuditLog::all()->toJson());
    }

    public function test_provider_failure_does_not_reveal_the_key(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['error' => 'Incorrect key gsk_very_secret'], 401)]);
        $organization = $this->createOrganization();

        foreach (['groq', 'gemini'] as $provider) {
            $assistant = AIAssistant::create([
                'organization_id' => $organization->id, 'name' => 'A', 'model' => 'm',
                'provider' => $provider, 'api_key' => 'gsk_very_secret',
            ]);
            Sanctum::actingAs($this->createUser($organization, Role::Member));

            $response = $this->postJson("/api/v1/ai/assistants/{$assistant->id}/chat", ['message' => 'hi'])->assertStatus(502);
            $this->assertStringNotContainsString('gsk_very_secret', $response->getContent());
        }

        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'gsk_very_secret'));
    }

    public function test_changes_are_audited(): void
    {
        $user = $this->createUser();
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/customers', ['name' => 'C', 'email' => 'c@example.test'])->json('data.id');
        $this->putJson("/api/v1/customers/$id", ['phone' => '123'])->assertOk();
        $this->deleteJson("/api/v1/customers/$id")->assertOk();

        $logs = AuditLog::where('resource_id', $id)->get();
        $this->assertEqualsCanonicalizing(['create', 'update', 'delete'], $logs->pluck('action')->all());
        $this->assertSame([$user->id], $logs->pluck('user_id')->unique()->values()->all());
        $this->assertSame(['fields' => ['phone']], $logs->firstWhere('action', 'update')->metadata);
    }

    public function test_organizations_may_use_the_same_sku(): void
    {
        $product = ['sku' => 'SKU-1', 'name' => 'P', 'cost_price' => 1, 'selling_price' => 2];

        Sanctum::actingAs($this->createUser());
        $this->postJson('/api/v1/products', $product)->assertCreated();
        $this->postJson('/api/v1/products', $product)->assertJsonValidationErrors('sku');

        Sanctum::actingAs($this->createUser());
        $this->postJson('/api/v1/products', $product)->assertCreated();
    }

    public function test_backfill_gives_each_organization_one_owner(): void
    {
        $organization = $this->createOrganization();
        $this->createUser($organization, null)->delete();
        $first = $this->createUser($organization, null);
        $second = $this->createUser($organization, null);
        User::withTrashed()->where('id', $first->id)->update(['created_at' => now()->subDay()]);

        $settled = $this->createOrganization();
        $earlier = $this->createUser($settled, null);
        $owner = $this->createUser($settled);

        $migration = require database_path('migrations/2026_12_31_000001_backfill_organization_roles.php');
        $migration->up();
        $migration->up();

        $this->assertSame(Role::Owner, $first->role());
        $this->assertSame(Role::Member, $second->role());
        $this->assertSame(Role::Member, $earlier->role());
        $this->assertSame(Role::Owner, $owner->role());
        $this->assertSame(2, Membership::where('role', 'owner')->count());
    }
}
