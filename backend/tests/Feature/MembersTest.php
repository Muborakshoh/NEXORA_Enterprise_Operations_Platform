<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** With real tokens, because the point is who can get in. */
class MembersTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password123';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createUser($this->createOrganization('Acme'));
        $this->as($this->owner);
    }

    private function as(User|string $user): void
    {
        $this->app['auth']->forgetGuards();
        $token = is_string($user) ? $user : $user->createToken('t', ['*'], now()->addHour())->plainTextToken;
        $this->withToken($token);
    }

    private function invite(string $email = 'New@Example.test', string $role = 'member')
    {
        return $this->postJson('/api/v1/organization/invitations', ['email' => $email, 'role' => $role]);
    }

    private function accept(string $token, array $attributes = [])
    {
        return $this->postJson('/api/v1/auth/accept-invitation', $attributes + [
            'token' => $token, 'name' => 'New', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ]);
    }

    public function test_an_invited_person_joins_with_their_own_password(): void
    {
        $invitation = $this->invite()->assertCreated()->assertJsonPath('data.email', 'new@example.test')->json('data');
        $this->assertStringNotContainsString($invitation['token'], $this->getJson('/api/v1/organization/invitations')->assertJsonPath('data.total', 1)->getContent());
        $this->assertStringNotContainsString($invitation['token'], Invitation::sole()->getRawOriginal('token_hash').AuditLog::all()->toJson());

        $this->flushHeaders();
        $this->postJson('/api/v1/auth/invitation', ['token' => $invitation['token']])->assertOk()
            ->assertExactJson(['success' => true, 'data' => ['email' => 'new@example.test', 'role' => 'member', 'organization_name' => 'Acme']]);
        $this->accept($invitation['token'], ['password' => 'weak', 'password_confirmation' => 'weak'])->assertJsonValidationErrors('password');
        $session = $this->accept($invitation['token'])->assertCreated()->assertJsonPath('data.user.role', 'member')->json('data');
        $this->accept($invitation['token'])->assertNotFound();

        $this->as($session['token']);
        $this->getJson('/api/v1/organization/members')->assertJsonPath('data.total', 2);
        $this->invite('other@example.test')->assertForbidden();
        $this->getJson('/api/v1/organization/invitations')->assertForbidden();
    }

    public function test_an_invitation_expires_is_replaced_and_revoked(): void
    {
        $first = $this->invite()->json('data.token');
        $second = $this->invite(role: 'viewer')->assertCreated()->json('data');
        $this->accept($first)->assertNotFound();

        $this->travel(8)->days();
        $this->accept($second['token'])->assertNotFound();
        $this->travelBack();

        $this->as($this->owner);
        $this->deleteJson("/api/v1/organization/invitations/{$second['id']}")->assertOk();
        $this->accept($second['token'])->assertNotFound();
        $this->assertSame(1, User::count());
    }

    public function test_an_admin_does_not_invite_admins(): void
    {
        $this->as($this->createUser($this->owner->organization, Role::Admin));

        $this->invite(role: 'admin')->assertForbidden();
        $this->invite(role: 'owner')->assertForbidden();
        $this->invite(role: 'member')->assertCreated();
    }

    public function test_an_address_in_use_is_not_invited(): void
    {
        $this->invite($this->createUser()->email)->assertJsonValidationErrors('email');
        $this->invite($this->owner->email)->assertJsonValidationErrors('email');
    }

    public function test_a_removed_member_loses_access_at_once_and_can_come_back(): void
    {
        $member = $this->createUser($this->owner->organization, Role::Member);
        $token = $member->createToken('t', ['*'], now()->addHour())->plainTextToken;

        $this->deleteJson("/api/v1/organization/members/{$member->id}")->assertOk();
        $this->getJson('/api/v1/organization/members')->assertJsonPath('data.total', 1);
        $this->as($token);
        $this->getJson('/api/v1/auth/user')->assertUnauthorized();

        $this->as($this->owner);
        $invitation = $this->invite($member->email, 'viewer')->assertCreated()->json('data.token');
        $this->accept($invitation)->assertCreated()->assertJsonPath('data.user.id', $member->id)->assertJsonPath('data.user.role', 'viewer');
    }

    public function test_removal_follows_the_hierarchy(): void
    {
        $admin = $this->createUser($this->owner->organization, Role::Admin);
        $this->deleteJson("/api/v1/organization/members/{$this->owner->id}")->assertForbidden();
        $this->deleteJson('/api/v1/organization/members/'.$this->createUser()->id)->assertNotFound();

        $this->as($admin);
        $this->deleteJson("/api/v1/organization/members/{$this->owner->id}")->assertForbidden();
        $this->deleteJson('/api/v1/organization/members/'.$this->createUser($this->owner->organization, Role::Viewer)->id)->assertOk();
    }

    public function test_a_new_password_signs_out_the_other_sessions(): void
    {
        $other = $this->owner->createToken('t', ['*'], now()->addHour())->plainTextToken;
        $current = $this->owner->createToken('t', ['*'], now()->addHour())->plainTextToken;
        $change = fn ($old) => $this->putJson('/api/v1/auth/password', [
            'current_password' => $old, 'password' => 'NewPassword456', 'password_confirmation' => 'NewPassword456',
        ]);

        $this->as($current);
        $change('wrong')->assertJsonValidationErrors('current_password');
        $change(self::PASSWORD)->assertOk();
        $this->patchJson('/api/v1/auth/user', ['name' => 'Renamed', 'email' => 'x@example.test'])->assertOk()->assertJsonPath('data.name', 'Renamed');
        $this->assertNotSame('x@example.test', $this->owner->refresh()->email);

        $this->as($other);
        $this->getJson('/api/v1/auth/user')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['email' => $this->owner->email, 'password' => 'NewPassword456'])->assertOk();
    }
}
