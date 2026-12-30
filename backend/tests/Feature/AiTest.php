<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Account;
use App\Models\AIAnalyticsResult;
use App\Models\AIAnomaly;
use App\Models\AIAnomalyDetector;
use App\Models\AIAssistant;
use App\Models\AIMessage;
use App\Models\AIRecommendation;
use App\Models\AITool;
use App\Models\AIToolExecution;
use App\Models\Customer;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The provider is always a stub here (Http::fake): these tests show what the
 * platform sends and how it treats answers, not what a real model says.
 */
class AiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Sanctum::actingAs($this->user = $this->createUser());
    }

    private function assistant(array $attributes = []): AIAssistant
    {
        return AIAssistant::create($attributes + [
            'organization_id' => $this->user->organization_id, 'name' => 'A', 'model' => 'm', 'provider' => 'groq', 'api_key' => 'key-1',
        ]);
    }

    private function groqAnswers(string|array $content): void
    {
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => is_string($content) ? $content : json_encode($content)]]]])]);
    }

    private function chat(AIAssistant $assistant)
    {
        return $this->postJson("/api/v1/ai/assistants/{$assistant->id}/chat", ['message' => 'hi']);
    }

    private function transactions(array $amountsPerDay): void
    {
        $account = Account::create([
            'organization_id' => $this->user->organization_id, 'name' => 'A', 'type' => 'bank', 'currency' => 'USD', 'created_by' => $this->user->id,
        ]);
        foreach ($amountsPerDay as $daysAgo => $amount) {
            Transaction::create([
                'organization_id' => $this->user->organization_id, 'account_id' => $account->id, 'type' => 'income', 'amount' => $amount,
                'currency' => 'USD', 'description' => 'Private note', 'date' => now()->subDays($daysAgo), 'status' => 'completed', 'created_by' => $this->user->id,
            ]);
        }
    }

    public function test_an_assistant_without_a_provider_is_unavailable_and_stores_nothing(): void
    {
        foreach ([['api_key' => null], ['provider' => null], ['provider' => 'custom']] as $attributes) {
            $response = $this->chat($this->assistant($attributes))->assertStatus(503);
            $this->assertStringContainsString('not connected to an AI provider', $response->json('message'));
        }
        $this->chat($this->assistant(['is_active' => false]))->assertConflict();

        $this->assertSame(0, AIMessage::count());
        $this->assertDatabaseCount('ai_conversations', 0);
        $this->postJson('/api/v1/ai/assistants', ['name' => 'A', 'model' => 'm', 'provider' => 'custom'])->assertJsonValidationErrors('provider');
    }

    public function test_a_failing_provider_is_an_error_not_a_message(): void
    {
        foreach ([Http::response([], 500), Http::response([], 429), Http::response(['choices' => []]), fn () => throw new ConnectionException('x')] as $answer) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(['*' => $answer]);
            $this->chat($this->assistant())->assertStatus(502);
        }
        $this->assertSame(0, AIMessage::count());
    }

    public function test_the_system_prompt_and_the_history_reach_the_provider(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Hel'], ['text' => 'lo']]]]]])]);
        $assistant = $this->assistant(['provider' => 'gemini', 'config' => ['system_prompt' => 'Be brief']]);

        $id = $this->chat($assistant)->assertOk()->assertJsonPath('data.message.content', 'Hello')->json('data.conversation_id');
        $this->postJson("/api/v1/ai/assistants/{$assistant->id}/chat", ['message' => 'again', 'conversation_id' => $id])->assertOk();

        Http::assertSent(fn ($r) => $r['systemInstruction']['parts'][0]['text'] === 'Be brief'
            && array_column($r['contents'], 'role') === ['user', 'model', 'user']
            && $r->hasHeader('x-goog-api-key', 'key-1'));
        $this->assertSame(['hi', 'Hello', 'again', 'Hello'], array_column($this->getJson("/api/v1/ai/conversations/$id")->json('data.messages'), 'content'));
    }

    public function test_a_key_is_checked_by_the_server_and_not_stored(): void
    {
        Http::fake(['api.groq.com/openai/v1/models' => Http::response(['data' => [
            ['id' => 'b', 'active' => true, 'context_window' => 8000], ['id' => 'a'], ['id' => 'old', 'active' => false],
        ]])]);
        $check = fn () => $this->postJson('/api/v1/ai/provider-models', ['provider' => 'groq', 'api_key' => 'gsk_secret']);
        $this->assertSame(['a', 'b'], array_column($check()->assertOk()->json('data.models'), 'id'));

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response(['error' => 'bad key gsk_secret'], 401)]);
        $this->assertStringNotContainsString('gsk_secret', $check()->assertStatus(502)->getContent());
        $this->assertSame(0, AIAssistant::count());

        Sanctum::actingAs($this->createUser($this->user->organization, Role::Member));
        $check()->assertForbidden();
    }

    public function test_an_analysis_sends_totals_and_keeps_the_answer(): void
    {
        $id = $this->postJson('/api/v1/ai/analytics', [
            'name' => 'Trend', 'type' => 'trend_analysis', 'data_source' => 'transactions', 'query' => ['metrics' => ['amount'], 'dimensions' => ['type', 'account_id']],
        ])->assertCreated()->json('data.id');
        $run = fn () => $this->postJson("/api/v1/ai/analytics/$id/run");

        $run()->assertStatus(503);
        $this->assistant();
        $run()->assertConflict()->assertJsonPath('message', 'There is no data to analyze yet.');

        $this->transactions([1 => 40, 2 => 60]);
        $this->groqAnswers(['summary' => 'Fine', 'insights' => [['type' => 'trend', 'title' => 'Up', 'description' => 'D', 'confidence' => 0.8, 'extra' => 1]]]);
        $run()->assertOk()->assertJsonPath('data.result.summary.text', 'Fine')
            ->assertJsonPath('data.result.insights', [['type' => 'trend', 'title' => 'Up', 'description' => 'D', 'confidence' => 0.8]]);

        Http::assertSent(function ($request) {
            $body = $request->body();

            return str_contains($body, 'income') && ! str_contains($body, 'Private note') && ! str_contains($body, 'account_id');
        });

        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->groqAnswers('Sorry, I cannot do that.');
        $run()->assertStatus(502);
        $this->assertSame(1, AIAnalyticsResult::count());
    }

    public function test_an_analysis_that_could_not_run_is_not_saved(): void
    {
        $this->postJson('/api/v1/ai/analytics', ['name' => 'X', 'type' => 'trend', 'data_source' => 'sales_data', 'query' => []])
            ->assertJsonValidationErrors('data_source');
        $this->postJson('/api/v1/ai/analytics', ['name' => 'X', 'type' => 'trend', 'data_source' => 'transactions', 'query' => ['metrics' => ['revenue']]])
            ->assertJsonValidationErrors('metric');
    }

    public function test_a_scheduled_analysis_keeps_its_error(): void
    {
        $this->postJson('/api/v1/ai/analytics', [
            'name' => 'S', 'type' => 'trend', 'data_source' => 'transactions', 'query' => [], 'schedule' => ['frequency' => 'daily', 'enabled' => true],
        ])->assertCreated();

        $this->artisan('analytics:run-due');
        $this->artisan('analytics:run-due');

        $this->assertStringContainsString('AI is not available', AIAnalyticsResult::where('status', 'failed')->sole()->error);
    }

    public function test_recommendations_come_from_the_provider_only(): void
    {
        $old = AIRecommendation::create([
            'organization_id' => $this->user->organization_id, 'type' => 'security', 'category' => 'security', 'title' => 'Old', 'description' => 'x',
            'impact' => 'low', 'source' => 'x', 'status' => 'new',
        ]);
        $kept = $old->replicate()->fill(['title' => 'Accepted', 'status' => 'accepted']);
        $kept->save();
        Customer::create(['organization_id' => $this->user->organization_id, 'name' => 'Ada Private', 'email' => 'ada@example.test', 'created_by' => $this->user->id]);
        $refresh = fn () => $this->postJson('/api/v1/ai/recommendations/refresh');

        $refresh()->assertStatus(503);
        $this->assertSame(2, AIRecommendation::count());

        $this->assistant();
        $item = ['type' => 'growth', 'category' => 'crm', 'title' => 'Call customers', 'description' => 'D', 'impact' => 'high', 'confidence' => 0.5];
        $this->groqAnswers(['recommendations' => [$item]]);
        $refresh()->assertOk()->assertJsonPath('data.summary.new', 1)->assertJsonPath('data.summary.accepted', 1);

        $this->assertSame('groq: m', AIRecommendation::where('status', 'new')->sole()->source);
        Http::assertSent(fn ($r) => str_contains($r->body(), 'customers') && ! str_contains($r->body(), 'ada@example.test') && ! str_contains($r->body(), 'Ada Private'));
    }

    public function test_a_tool_runs_a_real_query(): void
    {
        $this->transactions([1 => 40, 2 => 60]);
        $id = $this->postJson('/api/v1/ai/tools', ['name' => 'T', 'description' => 'D', 'category' => 'data_query', 'return_type' => 'object'])
            ->assertCreated()->json('data.id');
        $run = fn (array $arguments, ?string $tool = null) => $this->postJson('/api/v1/ai/tools/'.($tool ?? $id).'/execute', ['arguments' => $arguments]);

        $run(['data_source' => 'transactions', 'metric' => 'amount', 'aggregation_type' => 'sum'])
            ->assertCreated()->assertJsonPath('data.result.data.0.value_exact', '100.00');
        $run([])->assertJsonValidationErrors('data_source');

        $custom = AITool::create(['organization_id' => $this->user->organization_id, 'name' => 'C', 'description' => 'C', 'category' => 'custom', 'return_type' => 'x']);
        $run(['data_source' => 'transactions'], $custom->id)->assertStatus(501);
        $this->assertSame(1, AIToolExecution::count());

        Sanctum::actingAs($this->createUser($this->user->organization, Role::Member));
        $run(['data_source' => 'audit_logs'])->assertJsonValidationErrors('data_source');
    }

    public function test_a_detector_finds_an_unusual_day_once(): void
    {
        $days = array_fill_keys(range(2, 30), 100);
        $days[5] = 104;
        $days[1] = 500;
        $days[0] = 9999; // today is not over
        $this->transactions($days);
        $this->postJson('/api/v1/ai/anomaly/detectors', ['name' => 'D', 'data_source' => 'transactions', 'metric' => 'nope', 'algorithm' => 'statistical'])
            ->assertJsonValidationErrors('metric');
        $this->postJson('/api/v1/ai/anomaly/detectors', ['name' => 'D', 'data_source' => 'transactions', 'metric' => 'amount', 'algorithm' => 'lstm'])
            ->assertJsonValidationErrors('algorithm');
        $id = $this->postJson('/api/v1/ai/anomaly/detectors', ['name' => 'D', 'data_source' => 'transactions', 'metric' => 'amount', 'algorithm' => 'statistical'])
            ->assertCreated()->json('data.id');

        $this->postJson("/api/v1/ai/anomaly/detectors/$id/run")->assertOk()->assertJsonPath('data.anomalies_found', 1);
        $this->postJson("/api/v1/ai/anomaly/detectors/$id/run")->assertOk()->assertJsonPath('data.anomalies_found', 0);
        $this->artisan('anomalies:detect')->assertSuccessful();

        $anomaly = AIAnomaly::sole();
        $this->assertSame([now()->subDay()->toDateString(), 500.0, 'critical'], [$anomaly->timestamp->toDateString(), $anomaly->value, $anomaly->severity]);
        $this->assertEqualsWithDelta(100, $anomaly->expected_value, 1);
    }

    public function test_a_quiet_history_has_no_anomalies(): void
    {
        $this->transactions([1 => 10, 2 => 10, 3 => 10]);
        $id = $this->postJson('/api/v1/ai/anomaly/detectors', ['name' => 'D', 'data_source' => 'transactions', 'metric' => 'records', 'algorithm' => 'statistical'])
            ->assertCreated()->json('data.id');

        $this->postJson("/api/v1/ai/anomaly/detectors/$id/run")->assertOk()->assertJsonPath('data', ['days_checked' => 0, 'anomalies_found' => 0]);
    }

    public function test_a_detector_is_edited_switched_off_and_removed(): void
    {
        $this->transactions([1 => 10]);
        $create = fn (string $name) => $this->postJson('/api/v1/ai/anomaly/detectors', ['name' => $name, 'data_source' => 'transactions', 'metric' => 'amount', 'algorithm' => 'statistical'])->json('data.id');
        $url = '/api/v1/ai/anomaly/detectors/'.$create('D');

        $this->putJson($url, ['config' => ['sensitivity' => 'extreme']])->assertJsonValidationErrors('config.sensitivity');
        $this->putJson($url, ['name' => 'New', 'config' => ['sensitivity' => 'high']])->assertOk()->assertJsonPath('data.name', 'New');
        $this->postJson("$url/toggle", ['enabled' => false])->assertOk()->assertJsonPath('data.enabled', false);

        // A broken detector does not stop the nightly run of the others.
        $broken = AIAnomalyDetector::findOrFail($create('Broken'));
        $broken->forceFill(['data_source' => 'gone'])->save();
        $this->artisan('anomalies:detect')->expectsOutputToContain("Detector {$broken->id}")->assertSuccessful();

        $this->deleteJson($url)->assertOk();
        $this->getJson($url)->assertNotFound();
    }

    public function test_anomalies_and_recommendations_are_worked_off(): void
    {
        $detector = AIAnomalyDetector::create(['organization_id' => $this->user->organization_id, 'name' => 'D', 'data_source' => 'transactions', 'metric' => 'amount', 'algorithm' => 'statistical']);
        $anomaly = AIAnomaly::create(['detector_id' => $detector->id, 'timestamp' => now(), 'value' => 5, 'expected_value' => 1, 'deviation' => 4, 'severity' => 'high', 'status' => 'detected', 'context' => ['a' => 1], 'created_at' => now()]);
        $url = "/api/v1/ai/anomaly/anomalies/{$anomaly->id}";
        $this->postJson("$url/status", ['status' => 'gone'])->assertStatus(422);
        $this->postJson("$url/status", ['status' => 'investigating'])->assertOk()->assertJsonPath('data.resolved_at', null);
        $this->postJson("$url/resolve", ['resolution' => 'Known'])->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->assertSame(['a' => 1, 'resolution' => 'Known'], $anomaly->fresh()->context);

        $item = AIRecommendation::create(['organization_id' => $this->user->organization_id, 'type' => 'optimization', 'category' => 'finance', 'title' => 'T', 'description' => 'D', 'impact' => 'high', 'confidence' => 0.8, 'source' => 'm', 'status' => 'new']);
        $url = "/api/v1/ai/recommendations/{$item->id}";
        $this->postJson("$url/accept")->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->postJson("$url/implement")->assertOk()->assertJsonPath('data.status', 'implemented');
        $this->postJson("$url/reject", ['reason' => 'No'])->assertOk()->assertJsonPath('data.metadata.rejection_reason', 'No');
    }
}
