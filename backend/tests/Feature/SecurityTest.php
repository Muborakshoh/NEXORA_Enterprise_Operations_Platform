<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AIAssistant;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Attacks that the platform must withstand, found or confirmed by the security audit. */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->user = $this->createUser();
    }

    private function login(User $user, string $password, array $server = [])
    {
        return $this->withServerVariables($server + ['REMOTE_ADDR' => '198.51.100.1'])
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => $password]);
    }

    public static function changes(): array
    {
        return [
            'update' => ["update audit_logs set action = 'x'"],
            'delete' => ['delete from audit_logs'],
            'truncate' => ['truncate audit_logs'],
            'cascade from the user' => ['delete from users'],
            'cascade from the organization' => ['delete from organizations'],
        ];
    }

    #[DataProvider('changes')]
    public function test_audit_records_cannot_be_changed(string $sql): void
    {
        Sanctum::actingAs($this->user);
        $this->postJson('/api/v1/customers', ['name' => 'A', 'email' => 'a@example.test'])->assertCreated();
        $before = AuditLog::all()->toArray();
        $this->assertNotEmpty($before);

        try {
            DB::transaction(fn () => DB::statement($sql));
            $this->fail('The database accepted: '.$sql);
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }
        $this->assertSame($before, AuditLog::all()->toArray());
    }

    public function test_an_unreadable_user_agent_does_not_hide_a_sign_in(): void
    {
        $this->login($this->user, 'wrong', ['HTTP_USER_AGENT' => "bad\xff"])->assertUnprocessable();
        $this->login($this->user, 'Password123', ['HTTP_USER_AGENT' => "bad\xff"])->assertOk();

        $this->assertEqualsCanonicalizing(['login_failed', 'login_success'], SecurityEvent::pluck('type')->all());
        $this->assertSame(['login'], AuditLog::pluck('action')->all());
        $this->assertSame(1, UserSession::count());
    }

    public function test_guessing_from_many_addresses_is_limited(): void
    {
        for ($i = 0; $i < 100; $i++) {
            $this->login($this->user, 'wrong', ['REMOTE_ADDR' => '198.51.100.'.($i + 1)])->assertUnprocessable();
        }
        $this->login($this->user, 'Password123', ['REMOTE_ADDR' => '203.0.113.1'])->assertTooManyRequests();
        $this->login($this->createUser(), 'Password123', ['REMOTE_ADDR' => '203.0.113.1'])->assertOk();
    }

    public function test_one_address_cannot_lock_somebody_out(): void
    {
        for ($minute = 0; $minute < 30; $minute++) {
            for ($i = 0; $i < 6; $i++) {
                $this->login($this->user, 'wrong');
            }
            $this->travel(61)->seconds();
        }
        $this->login($this->user, 'wrong')->assertTooManyRequests();
        $this->login($this->user, 'Password123', ['REMOTE_ADDR' => '203.0.113.1'])->assertOk();
    }

    public function test_tool_results_are_as_confidential_as_their_source(): void
    {
        Sanctum::actingAs($this->user);
        $tool = $this->postJson('/api/v1/ai/tools', ['name' => 'T', 'description' => 'D', 'category' => 'data_query', 'return_type' => 'object'])->json('data.id');
        foreach (['audit_logs', 'security_events', 'customers'] as $source) {
            $this->postJson("/api/v1/ai/tools/{$tool}/execute", ['arguments' => ['data_source' => $source, 'aggregation_type' => 'count']])->assertCreated();
        }
        $this->getJson('/api/v1/ai/tools/executions')->assertJsonPath('data.total', 3);

        Sanctum::actingAs($this->createUser($this->user->organization, Role::Viewer));
        $this->getJson('/api/v1/ai/tools/executions')->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.executions.0.arguments.data_source', 'customers');
    }

    public function test_recommendations_do_not_carry_security_figures(): void
    {
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => '{"recommendations": []}']]]])]);
        AIAssistant::create(['organization_id' => $this->user->organization_id, 'name' => 'A', 'model' => 'm', 'provider' => 'groq', 'api_key' => 'k']);
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/ai/recommendations/refresh')->assertOk();
        Http::assertSent(fn ($request) => str_contains($request->body(), 'open_deals') && ! str_contains($request->body(), 'suspicious_activities'));
    }

    public function test_a_provider_key_is_never_sent_to_another_provider(): void
    {
        $assistant = AIAssistant::create(['organization_id' => $this->user->organization_id, 'name' => 'A', 'model' => 'm', 'provider' => 'groq', 'api_key' => 'groq-key']);
        Sanctum::actingAs($this->user);
        $url = '/api/v1/ai/assistants/'.$assistant->id;

        $this->putJson($url, ['provider' => 'gemini', 'model' => 'g'])->assertJsonValidationErrors('api_key');
        $this->assertSame('groq', $assistant->refresh()->provider);
        $this->putJson($url, ['provider' => 'groq', 'model' => 'm2'])->assertOk()->assertJsonPath('data.model', 'm2');
        $this->putJson($url, ['provider' => 'gemini', 'model' => 'g', 'api_key' => 'gemini-key'])->assertOk();
        $this->assertSame('gemini-key', $assistant->refresh()->api_key);
    }

    public function test_requests_and_expensive_requests_are_limited_per_user(): void
    {
        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/customers')->assertHeader('X-RateLimit-Limit', 300);
        $this->getJson('/api/v1/security/audit/export')->assertHeader('X-RateLimit-Limit', 60);
    }

    public function test_unreadable_text_is_rejected_and_injection_is_only_text(): void
    {
        Sanctum::actingAs($this->user);
        $this->postJson('/api/v1/customers', ['name' => "A\0B", 'email' => 'a@example.test'])->assertUnprocessable();
        $this->getJson('/api/v1/customers?search=%FF')->assertUnprocessable();
        $this->getJson('/api/v1/customers?status[]=a%00b')->assertUnprocessable();

        $text = "'; drop table customers; -- <script>alert(1)</script>";
        $this->postJson('/api/v1/customers', ['name' => $text, 'email' => 'a@example.test'])->assertCreated()->assertJsonPath('data.name', $text);
        $this->getJson('/api/v1/customers?search='.urlencode("' or 1=1 --"))->assertOk()->assertJsonPath('data.total', 0);
        $this->assertSame(1, Customer::count());
    }

    public function test_only_the_frontend_may_read_answers_and_nobody_may_cache_them(): void
    {
        config(['cors.allowed_origins' => ['https://app.example.test']]);
        $this->getJson('/api/v1/auth/user', ['Origin' => 'https://evil.example.test'])
            ->assertUnauthorized()
            ->assertHeaderMissing('Access-Control-Allow-Credentials')
            ->assertHeader('Access-Control-Allow-Origin', 'https://app.example.test');

        Sanctum::actingAs($this->user);
        $this->assertStringContainsString('no-store', $this->getJson('/api/v1/auth/user')->headers->get('Cache-Control'));
    }

    public function test_a_name_change_is_audited(): void
    {
        Sanctum::actingAs($this->user);
        $this->patchJson('/api/v1/auth/user', ['name' => 'New', 'organization_id' => $this->createOrganization()->id])->assertOk();

        $this->assertSame($this->user->organization_id, $this->user->refresh()->organization_id);
        $this->assertSame(['fields' => ['name']], AuditLog::sole()->metadata);
    }
}
