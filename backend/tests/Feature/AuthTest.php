<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Correct-Horse-1';

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Jane Roe',
            'email' => 'jane@example.test',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'organization_name' => 'Acme',
        ], $overrides);
    }

    private function user(string $email = 'jane@example.test'): User
    {
        $organization = Organization::create(['name' => 'Acme', 'slug' => 'acme-'.uniqid()]);

        return User::create([
            'name' => 'Jane Roe',
            'email' => $email,
            'password' => self::PASSWORD,
            'organization_id' => $organization->id,
        ]);
    }

    private function login(array $overrides = [], array $server = [])
    {
        return $this->withServerVariables($server)->postJson('/api/v1/auth/login', array_merge([
            'email' => 'jane@example.test',
            'password' => self::PASSWORD,
        ], $overrides));
    }

    public function test_register_returns_a_working_token_and_no_secrets(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->payload())
            ->assertCreated()
            ->assertJsonStructure(['success', 'data' => ['user' => ['id', 'name', 'email'], 'token', 'expires_at']]);

        $this->assertStringNotContainsString('"password"', $response->getContent());
        $this->assertStringNotContainsString('two_factor_secret', $response->getContent());
        $this->assertTrue(Hash::check(self::PASSWORD, User::sole()->password));

        $this->withToken($response->json('data.token'))->getJson('/api/v1/auth/user')
            ->assertOk()
            ->assertJsonPath('data.email', 'jane@example.test');
    }

    public function test_organizations_may_share_a_name(): void
    {
        $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated();
        $this->postJson('/api/v1/auth/register', $this->payload(['email' => 'other@example.test']))->assertCreated();

        $this->assertSame(2, Organization::where('name', 'Acme')->count());
    }

    public function test_register_ignores_a_client_supplied_organization(): void
    {
        $victim = $this->user('victim@example.test')->organization_id;

        $this->postJson('/api/v1/auth/register', $this->payload(['organization_id' => $victim]))->assertCreated();

        $this->assertNotSame($victim, User::where('email', 'jane@example.test')->sole()->organization_id);
    }

    public function test_register_leaves_nothing_behind_when_it_fails(): void
    {
        User::creating(fn () => throw new RuntimeException('database failure'));

        try {
            $this->postJson('/api/v1/auth/register', $this->payload())->assertServerError();
        } finally {
            User::flushEventListeners();
            User::clearBootedModels();
        }

        $this->assertSame(0, Organization::count());
        $this->assertSame(0, User::count());
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_register_validates_on_the_server(): void
    {
        $this->user();

        $this->postJson('/api/v1/auth/register', $this->payload(['email' => 'JANE@example.test']))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/auth/register', $this->payload(['email' => ['x']]))
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        foreach (['short1A', 'alllowercase1', 'NoDigitsHere', str_repeat('Aa1', 30)] as $password) {
            $this->postJson('/api/v1/auth/register', $this->payload([
                'email' => 'new@example.test', 'password' => $password, 'password_confirmation' => $password,
            ]))->assertUnprocessable()->assertJsonValidationErrors('password');
        }

        $this->assertSame(1, Organization::count());
    }

    public function test_login_ignores_email_case(): void
    {
        $this->user('Jane@Example.test');

        $this->login()->assertOk()->assertJsonPath('data.user.email', 'Jane@Example.test');
    }

    public function test_wrong_password_and_unknown_account_look_the_same(): void
    {
        $user = $this->user();

        $wrong = $this->login(['password' => 'Wrong-Horse-1'])->assertUnprocessable();
        $unknown = $this->login(['email' => 'nobody@example.test'])->assertUnprocessable();

        $this->assertSame($wrong->json(), $unknown->json());
        $this->assertSame(1, SecurityEvent::where('user_id', $user->id)->where('type', 'login_failed')->count());
    }

    public function test_login_is_rate_limited_per_account_and_address(): void
    {
        $this->user();

        for ($i = 0; $i < 5; $i++) {
            $this->login(['password' => 'Wrong-Horse-1'])->assertUnprocessable();
        }

        $this->login()->assertTooManyRequests()->assertHeader('Retry-After');
        $this->login([], ['REMOTE_ADDR' => '198.51.100.7'])->assertOk();
    }

    public function test_forwarded_address_cannot_bypass_the_limit_without_a_trusted_proxy(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->withHeader('X-Forwarded-For', "198.51.100.$i")->login(['password' => 'x'])->assertUnprocessable();
        }

        $this->withHeader('X-Forwarded-For', '198.51.100.99')->login(['password' => 'x'])->assertTooManyRequests();
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/v1/auth/register')->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/register', $this->payload())->assertTooManyRequests();
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $this->user();
        $first = $this->login()->json('data.token');
        $second = $this->login()->json('data.token');

        $this->withToken($first)->postJson('/api/v1/auth/logout')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($first)->getJson('/api/v1/auth/user')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($second)->getJson('/api/v1/auth/user')->assertOk();
        $this->assertSame(1, UserSession::where('is_active', true)->count());
    }

    public function test_token_expires(): void
    {
        config(['sanctum.expiration' => 60]);
        $this->user();
        $token = $this->login()->json('data.token');

        $this->travel(59)->minutes();
        $this->withToken($token)->getJson('/api/v1/auth/user')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->travel(2)->minutes();
        $this->withToken($token)->getJson('/api/v1/auth/user')->assertUnauthorized();
    }

    public function test_missing_token_is_401_json_even_without_an_accept_header(): void
    {
        $this->get('/api/v1/auth/user')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }
}
