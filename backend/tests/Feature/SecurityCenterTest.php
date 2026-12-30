<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SecurityEvent;
use App\Models\SuspiciousActivity;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Handling of events, suspicious activity, rules, sessions and the audit log. */
class SecurityCenterTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/security/';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->user = $this->createUser());
    }

    private function event(array $attributes = []): SecurityEvent
    {
        return SecurityEvent::create($attributes + [
            'organization_id' => $this->user->organization_id, 'type' => 'login_failed', 'severity' => 'high', 'title' => 'T',
            'description' => 'D', 'source' => 'authentication', 'ip_address' => '192.0.2.1', 'metadata' => ['kept' => 1],
        ]);
    }

    private function activity(array $attributes = []): SuspiciousActivity
    {
        return SuspiciousActivity::create($attributes + [
            'organization_id' => $this->user->organization_id, 'type' => 'brute_force', 'confidence' => 90, 'title' => 'T',
            'description' => 'D', 'ip_address' => '192.0.2.1', 'indicators' => [], 'status' => 'detected',
        ]);
    }

    public function test_an_event_is_acknowledged_and_then_resolved(): void
    {
        $url = self::API.'events/'.$this->event()->id;

        $this->postJson("$url/acknowledge")->assertOk()
            ->assertJsonPath('data.status', 'acknowledged')->assertJsonPath('data.acknowledged_by_user.id', $this->user->id);
        $this->postJson("$url/resolve", ['resolution' => str_repeat('x', 2001)])->assertJsonValidationErrors('resolution');
        $this->postJson("$url/resolve", ['resolution' => 'Key replaced'])->assertOk()->assertJsonPath('data.status', 'resolved');

        $event = $this->getJson($url)->assertOk()->json('data');
        $this->assertSame(['kept' => 1, 'resolution' => 'Key replaced'], $event['metadata']);
        $this->assertNotNull($event['resolved_at']);
        $this->assertSame(2, AuditLog::where('resource_id', $event['id'])->where('action', 'update')->count());
    }

    public function test_a_closed_entry_stays_closed(): void
    {
        foreach (['events' => $this->event(), 'suspicious' => $this->activity()] as $path => $record) {
            $url = self::API."$path/{$record->id}";
            $this->postJson("$url/false-positive", ['reason' => 'A test'])->assertOk()->assertJsonPath('data.status', 'false_positive');
            $this->postJson("$url/resolve")->assertStatus(409);
            $this->postJson($url.($path === 'events' ? '/acknowledge' : '/investigate'))->assertStatus(409);
            $this->assertSame('false_positive', $record->fresh()->status);
        }
    }

    public function test_an_activity_is_investigated_confirmed_and_resolved_by_name(): void
    {
        $url = self::API.'suspicious/'.$this->activity()->id;

        $this->postJson("$url/investigate")->assertOk()->assertJsonPath('data.status', 'investigating')->assertJsonPath('data.reviewed', false);
        $this->postJson("$url/confirm", ['notes' => 'Real'])->assertOk()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.resolution', 'Real');
        $this->postJson("$url/resolve", ['resolution' => 'Blocked'])->assertOk()
            ->assertJsonPath('data.reviewed_by', $this->user->id)->assertJsonPath('data.resolution', 'Blocked');
        $this->getJson(self::API.'suspicious')->assertJsonPath('data.summary.resolved', 1)->assertJsonPath('data.summary.detected', 0);
    }

    public function test_activities_are_filtered(): void
    {
        $other = $this->createUser($this->user->organization);
        $match = $this->activity(['user_id' => $other->id, 'type' => 'failed_logins', 'ip_address' => '198.51.100.7', 'title' => 'Found']);
        $this->activity(['confidence' => 20, 'status' => 'resolved', 'created_at' => now()]);

        foreach (['type=failed_logins', 'status=detected', "user_id={$other->id}", 'ip_address=198.51.100.7', 'min_confidence=50', 'search=found'] as $query) {
            $this->assertSame([$match->id], array_column($this->getJson(self::API."suspicious?$query")->assertOk()->json('data.activities'), 'id'), $query);
        }
        $this->getJson(self::API.'suspicious?user_id=1')->assertStatus(422);
    }

    public function test_the_audit_log_is_filtered_and_exported_the_same_way(): void
    {
        $this->postJson('/api/v1/customers', ['name' => 'Ada', 'email' => 'ada@example.test'])->assertCreated();
        $customer = $this->postJson('/api/v1/customers', ['name' => '=Eve', 'email' => 'eve@example.test'])->assertCreated()->json('data.id');
        $this->putJson("/api/v1/customers/$customer", ['name' => '=Eva'])->assertOk();

        $count = fn (string $query) => $this->getJson(self::API."audit?$query")->assertOk()->json('data.total');
        $this->assertSame(3, $count("user_id={$this->user->id}"));
        $this->assertSame(2, $count("resource_id=$customer"));
        $this->assertSame(1, $count("resource_id=$customer&action=update"));
        $this->assertSame(3, $count('resource_type=customer&ip_address=127.0.0.1'));
        $this->assertSame(0, $count('ip_address=192.0.2.1'));
        $this->getJson(self::API.'audit?resource_id=1')->assertStatus(422);

        $json = json_decode($this->get(self::API."audit/export?format=json&resource_id=$customer")->assertOk()->streamedContent(), true);
        $this->assertCount(2, $json);
        $this->getJson(self::API.'audit/'.$json[0]['id'])->assertOk()->assertJsonPath('data.resource_id', $customer);

        $csv = $this->get(self::API."audit/export?resource_id=$customer")->assertOk()->streamedContent();
        $this->assertSame(3, substr_count($csv, "\n"));
        $this->assertStringContainsString("'=Eve", $csv);
        $this->assertSame(2, $count('action=export'));
    }

    public function test_rules_are_kept_and_checked(): void
    {
        $rule = [
            'name' => 'R', 'type' => 'detection', 'conditions' => [['field' => 'ip', 'operator' => 'eq', 'value' => '192.0.2.1']],
            'actions' => [['type' => 'alert']],
        ];
        $this->postJson(self::API.'rules', ['type' => 'x', 'actions' => [['type' => 'shell']]] + $rule)
            ->assertJsonValidationErrors(['type', 'actions.0.type']);
        $id = $this->postJson(self::API.'rules', $rule)->assertCreated()->json('data.id');
        $url = self::API."rules/$id";

        $this->putJson($url, ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.name', 'Renamed')->assertJsonPath('data.actions.0.type', 'alert');
        $this->postJson("$url/toggle", ['enabled' => false])->assertOk()->assertJsonPath('data.enabled', false);
        $this->getJson(self::API.'rules')->assertJsonPath('data.total', 1);
        $this->deleteJson($url)->assertOk();
        $this->getJson($url)->assertNotFound();
    }

    public function test_a_session_is_seen_and_revoked_only_by_its_user(): void
    {
        $this->app['auth']->forgetGuards();
        $user = $this->createUser($this->user->organization, attributes: ['email' => 'sam@example.test']);
        $agents = ['Mozilla/5.0 (Windows NT 10.0) Firefox/140.0', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0) Mobile Safari/604.1'];
        [$laptop, $phone] = array_map(fn (string $agent) => $this->withHeader('User-Agent', $agent)
            ->postJson('/api/v1/auth/login', ['email' => 'sam@example.test', 'password' => 'Password123'])->assertOk()->json('data.token'), $agents);
        $as = function (string $token) {
            $this->app['auth']->forgetGuards();

            return $this->withToken($token);
        };

        $current = $as($laptop)->getJson(self::API.'sessions/current')->assertOk()
            ->assertJsonPath('data.browser', 'Firefox')->assertJsonPath('data.os', 'Windows')->json('data.id');
        $other = UserSession::where('user_id', $user->id)->whereKeyNot($current)->sole();
        $this->assertSame(['mobile', 'Safari', 'iOS'], [$other->device_type, $other->browser, $other->os]);

        // Even an owner cannot touch the session of a colleague.
        $owner = $this->user->createToken('t')->plainTextToken;
        $as($owner)->getJson(self::API."sessions/{$other->id}")->assertNotFound();
        $as($owner)->postJson(self::API."sessions/{$other->id}/revoke")->assertNotFound();
        $as($phone)->getJson('/api/v1/auth/user')->assertOk();

        $as($laptop)->postJson(self::API."sessions/{$other->id}/revoke")->assertOk();
        $as($phone)->getJson('/api/v1/auth/user')->assertUnauthorized();
        $as($laptop)->getJson(self::API."sessions/{$other->id}")->assertOk()->assertJsonPath('data.is_active', false);
        $as($laptop)->getJson(self::API.'sessions/not-a-uuid')->assertNotFound();
    }

    public function test_revoking_the_others_keeps_the_current_session(): void
    {
        $this->app['auth']->forgetGuards();
        $this->createUser($this->user->organization, attributes: ['email' => 'sam@example.test']);
        $tokens = array_map(fn () => $this->postJson('/api/v1/auth/login', ['email' => 'sam@example.test', 'password' => 'Password123'])->json('data.token'), [1, 2, 3]);
        $status = function (string $token) {
            $this->app['auth']->forgetGuards();

            return $this->withToken($token)->getJson('/api/v1/auth/user')->status();
        };

        $this->withToken($tokens[1])->postJson(self::API.'sessions/revoke-others')->assertOk();
        $this->assertSame([401, 200, 401], array_map($status, $tokens));
        $this->withToken($tokens[1])->getJson(self::API.'sessions')->assertJsonPath('data.summary.active', 1);
    }
}
