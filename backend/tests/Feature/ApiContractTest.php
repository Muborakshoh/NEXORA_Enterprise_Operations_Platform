<?php

namespace Tests\Feature;

use App\Models\AIAnomaly;
use App\Models\AIAnomalyDetector;
use App\Models\AIAssistant;
use App\Models\AIConversation;
use App\Models\AIMessage;
use App\Models\AIRecommendation;
use App\Models\AITool;
use App\Models\AIToolExecution;
use App\Models\AnalyticsExport;
use App\Models\AnalyticsReport;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The shapes that src/core/api and src/core/types rely on. */
class ApiContractTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->user = $this->createUser());
    }

    private function org(): array
    {
        return ['organization_id' => $this->user->organization_id];
    }

    private function report(string $name, array $attributes = []): AnalyticsReport
    {
        return AnalyticsReport::create($this->org() + $attributes + [
            'name' => $name, 'type' => 'custom', 'data_source' => 'transactions', 'query' => ['metrics' => []],
        ]);
    }

    private function names(string $uri, string $key): array
    {
        return collect($this->getJson('/api/v1/'.$uri)->assertOk()->json("data.$key"))->pluck('name')->sort()->values()->all();
    }

    /** @return array<string, array{string, string}> */
    public static function lists(): array
    {
        return array_map(fn ($key) => explode(' ', $key), [
            'ai/assistants assistants', 'ai/tools tools', 'ai/tools/executions executions', 'ai/analytics analytics',
            'ai/anomaly/detectors detectors', 'ai/anomaly/anomalies anomalies', 'ai/recommendations recommendations',
            'ai/conversations conversations', 'analytics/dashboards dashboards', 'analytics/reports reports',
            'analytics/exports exports', 'analytics/aggregations aggregations', 'analytics/data-sources data_sources',
            'security/events events', 'security/audit logs', 'security/sessions sessions',
            'security/suspicious activities', 'security/rules rules', 'organization/members members',
            'organization/invitations invitations', 'customers customers', 'leads leads', 'deals deals', 'accounts accounts',
            'transaction-categories categories', 'transactions transactions', 'invoices invoices', 'payments payments',
            'product-categories categories', 'products products', 'warehouses warehouses', 'suppliers suppliers', 'stock stock',
            'stock-movements movements', 'servers servers', 'services services', 'infrastructure-alerts alerts',
        ]);
    }

    #[DataProvider('lists')]
    public function test_lists_share_one_shape(string $uri, string $key): void
    {
        $response = $this->getJson("/api/v1/$uri")->assertOk()->assertJsonPath('success', true);

        $this->assertIsArray($response->json("data.$key"));
        $this->assertIsInt($response->json('data.total'));
    }

    public function test_lists_are_paged_by_limit_and_offset(): void
    {
        // Same created_at for all: the order must still be stable.
        $this->travelTo(now()->startOfSecond());
        foreach (range(1, 5) as $i) {
            $this->report("R$i");
        }

        $seen = [];
        foreach ([0, 2, 4] as $offset) {
            $page = $this->getJson("/api/v1/analytics/reports?limit=2&offset=$offset")->assertJsonPath('data.total', 5);
            $seen = [...$seen, ...array_column($page->json('data.reports'), 'name')];
        }

        $this->assertEqualsCanonicalizing(['R1', 'R2', 'R3', 'R4', 'R5'], $seen);
    }

    public function test_several_values_and_flags_filter(): void
    {
        $this->report('A', ['schedule' => ['frequency' => 'daily', 'enabled' => true]]);
        $this->report('B', ['type' => 'template']);
        $this->report('C', ['type' => 'on_demand', 'data_source' => 'audit_logs']);

        $this->assertSame(['A', 'B'], $this->names('analytics/reports?type=custom,template', 'reports'));
        $this->assertSame(['A'], $this->names('analytics/reports?scheduled=true', 'reports'));
        $this->assertSame(['B', 'C'], $this->names('analytics/reports?scheduled=false', 'reports'));
        $this->assertSame(['C'], $this->names('analytics/reports?data_source=audit_logs', 'reports'));
        $this->getJson('/api/v1/analytics/reports?scheduled=maybe')->assertJsonValidationErrors('scheduled');
    }

    public function test_search_treats_wildcards_as_text(): void
    {
        $this->report('100% done');
        $this->report('Other', ['description' => 'growth of 100 percent']);

        $this->assertSame(['100% done'], $this->names('analytics/reports?search='.urlencode('100%'), 'reports'));
        $this->assertSame(['Other'], $this->names('analytics/reports?search=GROWTH', 'reports'));
        $this->getJson('/api/v1/customers?search[]=x')->assertUnprocessable();
    }

    public function test_date_filter_includes_the_last_day_and_respects_offsets(): void
    {
        $this->travelTo('2026-03-10 22:30:00');
        AnalyticsExport::create($this->org() + ['name' => 'X', 'type' => 'data', 'format' => 'csv', 'data_source' => 'transactions']);

        foreach ([
            'date_from=2026-03-10&date_to=2026-03-10' => 1,
            'date_to=2026-03-09' => 0,
            // 22:30 UTC is 01:30 of the next day at +03:00
            'date_from='.urlencode('2026-03-11T00:00:00+03:00') => 1,
            'date_from='.urlencode('2026-03-11T02:00:00+03:00') => 0,
        ] as $filter => $expected) {
            $this->assertSame($expected, $this->getJson("/api/v1/analytics/exports?$filter")->json('data.total'), $filter);
        }
    }

    public function test_security_events_filter_and_summarize(): void
    {
        foreach ([['high', 'api', 'active'], ['low', 'user', 'false_positive']] as [$severity, $source, $status]) {
            SecurityEvent::create($this->org() + [
                'type' => 'custom', 'severity' => $severity, 'title' => $source, 'description' => 'x',
                'source' => $source, 'ip_address' => '192.0.2.1', 'status' => $status,
            ]);
        }

        $this->getJson('/api/v1/security/events?source=api&limit=1')
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.events.0.title', 'api')
            ->assertJsonPath('data.summary.total', 2)
            ->assertJsonPath('data.summary.high', 1)
            ->assertJsonPath('data.summary.active', 1)
            ->assertJsonPath('data.summary.critical', 0);
    }

    public function test_anomalies_have_numbers_and_a_flat_summary(): void
    {
        $detector = AIAnomalyDetector::create($this->org() + ['name' => 'D', 'data_source' => 'transactions', 'metric' => 'amount', 'algorithm' => 'statistical']);
        $anomaly = AIAnomaly::create([
            'detector_id' => $detector->id, 'timestamp' => now(), 'value' => 2.5, 'expected_value' => 1.25,
            'deviation' => 100.5, 'severity' => 'high', 'status' => 'detected', 'context' => ['host' => 'a'], 'created_at' => now(),
        ]);

        $this->getJson('/api/v1/ai/anomaly/anomalies')
            ->assertJsonPath('data.anomalies.0.value', 2.5)
            ->assertJsonPath('data.anomalies.0.expected_value', 1.25)
            ->assertJsonPath('data.anomalies.0.deviation', 100.5)
            ->assertJsonPath('data.summary.total', 1)
            ->assertJsonPath('data.summary.detected', 1)
            ->assertJsonPath('data.summary.resolved', 0);

        $this->postJson("/api/v1/ai/anomaly/anomalies/{$anomaly->id}/resolve", ['resolution' => 'restarted'])
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.context', ['host' => 'a', 'resolution' => 'restarted']);
        $this->assertNotNull($anomaly->refresh()->resolved_at);

        $this->postJson("/api/v1/ai/anomaly/anomalies/{$anomaly->id}/status", ['status' => 'investigating'])
            ->assertJsonPath('data.resolved_at', null);
    }

    public function test_recommendation_confidence_is_a_number(): void
    {
        AIRecommendation::create($this->org() + [
            'type' => 'security', 'category' => 'security', 'title' => 'R', 'description' => 'R', 'impact' => 'low',
            'source' => 'x', 'confidence' => 0.85,
        ]);

        $this->getJson('/api/v1/ai/recommendations')
            ->assertJsonPath('data.recommendations.0.confidence', 0.85)
            ->assertJsonPath('data.summary.new', 1);
    }

    public function test_created_records_include_defaults(): void
    {
        $this->postJson('/api/v1/ai/assistants', ['name' => 'A', 'model' => 'm'])
            ->assertCreated()->assertJsonPath('data.is_active', true);
        $this->postJson('/api/v1/ai/anomaly/detectors', ['name' => 'D', 'data_source' => 'transactions', 'metric' => 'amount', 'algorithm' => 'statistical'])
            ->assertCreated()->assertJsonPath('data.enabled', true);
        $this->postJson('/api/v1/customers', ['name' => 'C', 'email' => 'c@example.test'])
            ->assertCreated()->assertJsonPath('data.status', 'prospect');
        $this->postJson('/api/v1/products', ['sku' => 'S', 'name' => 'P', 'cost_price' => 1, 'selling_price' => 2])
            ->assertCreated()->assertJsonPath('data.is_active', true)->assertJsonPath('data.unit', 'pcs');
    }

    public function test_empty_values_are_rejected_instead_of_failing(): void
    {
        $tool = ['name' => 'T', 'category' => 'data_query', 'return_type' => 'object'];
        $this->postJson('/api/v1/ai/tools', $tool + ['description' => ''])->assertJsonValidationErrors('description');
        $this->postJson('/api/v1/customers', ['name' => 'C', 'email' => 'c@example.test', 'status' => null])->assertJsonValidationErrors('status');
        $this->putJson('/api/v1/analytics/reports/'.$this->report('R')->id, ['query' => null])->assertJsonValidationErrors('query');
        $this->postJson('/api/v1/ai/assistants', ['name' => 'A', 'model' => 'm', 'config' => ['temperature' => 'hot']])
            ->assertJsonValidationErrors('config.temperature');
    }

    public function test_schedule_can_only_be_switched_when_there_is_one(): void
    {
        $schedule = ['frequency' => 'daily', 'timezone' => 'UTC', 'enabled' => false];
        $id = $this->postJson('/api/v1/analytics/reports', [
            'name' => 'S', 'type' => 'scheduled', 'data_source' => 'transactions', 'query' => ['metrics' => []], 'schedule' => $schedule,
        ])->assertCreated()->json('data.id');

        $this->assertEquals(
            array_merge($schedule, ['enabled' => true]),
            $this->postJson("/api/v1/analytics/reports/$id/toggle-schedule", ['enabled' => true])->assertOk()->json('data.schedule'),
        );
        $this->postJson('/api/v1/analytics/reports/'.$this->report('R')->id.'/toggle-schedule', ['enabled' => true])->assertConflict();
    }

    public function test_tool_executions_and_conversations_filter(): void
    {
        foreach (['T1', 'T2'] as $name) {
            $tool = AITool::create($this->org() + ['name' => $name, 'description' => 'T', 'category' => 'custom', 'return_type' => 'string']);
            AIToolExecution::create(['tool_id' => $tool->id, 'tool_name' => $name, 'execution_time_ms' => 1, 'created_at' => now()]);
            $assistant = AIAssistant::create($this->org() + ['name' => $name, 'model' => 'm']);
            AIConversation::create(['assistant_id' => $assistant->id, 'user_id' => $this->user->id, 'title' => $name]);
        }

        $this->getJson("/api/v1/ai/tools/executions?tool_id={$tool->id}")
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.executions.0.tool_name', 'T2');
        $this->getJson("/api/v1/ai/conversations?assistant_id={$assistant->id}")
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.conversations.0.title', 'T2');
    }

    public function test_conversation_title_survives_cyrillic_text(): void
    {
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'ok']]]])]);
        $assistant = AIAssistant::create($this->org() + ['name' => 'A', 'model' => 'm', 'provider' => 'groq', 'api_key' => 'test-key']);
        $message = 'a'.str_repeat('Ж', 80);

        $id = $this->postJson("/api/v1/ai/assistants/{$assistant->id}/chat", ['message' => $message])
            ->assertOk()->json('data.conversation_id');

        $this->assertSame(mb_substr($message, 0, 50), AIConversation::findOrFail($id)->title);
        $this->getJson("/api/v1/ai/conversations/$id")->assertJsonPath('data.messages.0.content', $message);
    }

    public function test_the_provider_gets_the_latest_messages_of_the_conversation(): void
    {
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'ok']]]])]);
        $assistant = AIAssistant::create($this->org() + ['name' => 'A', 'model' => 'm', 'provider' => 'groq', 'api_key' => 'test-key']);
        $conversation = AIConversation::create(['assistant_id' => $assistant->id, 'user_id' => $this->user->id, 'title' => 'T']);
        foreach (range(1, 25) as $i) {
            AIMessage::create(['conversation_id' => $conversation->id, 'role' => 'user', 'content' => "m$i", 'created_at' => now()->subMinutes(60 - $i)]);
        }

        $this->postJson("/api/v1/ai/assistants/{$assistant->id}/chat", ['message' => 'now', 'conversation_id' => $conversation->id])
            ->assertOk()->assertJsonPath('data.message.content', 'ok');

        Http::assertSent(fn ($request) => array_column($request['messages'], 'content')
            === [...array_map(fn ($i) => "m$i", range(6, 25)), 'now']);
    }

    public function test_errors_share_one_shape_and_name_no_classes(): void
    {
        $missing = $this->getJson('/api/v1/analytics/reports/'.fake()->uuid())->assertNotFound();
        $this->assertSame(['success' => false, 'message' => 'Not found.'], array_intersect_key($missing->json(), ['success' => 1, 'message' => 1]));

        $this->postJson('/api/v1/analytics/reports', [])->assertUnprocessable()
            ->assertJsonPath('success', false)->assertJsonStructure(['message', 'errors' => ['name']]);

        $export = AnalyticsExport::create($this->org() + ['name' => 'X', 'type' => 'data', 'format' => 'csv', 'data_source' => 'transactions'])->id;
        $this->getJson("/api/v1/analytics/exports/$export/download")->assertConflict()
            ->assertJsonPath('message', 'The export is not ready.');
    }
}
