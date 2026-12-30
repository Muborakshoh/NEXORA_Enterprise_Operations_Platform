<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * An invitation is a link that its author passes on. Whoever opens it chooses
 * their own password, so nobody else ever knows it.
 */
class InvitationService
{
    private const VALID_DAYS = 7;

    public function __construct(private readonly AuthService $auth) {}

    /**
     * A new invitation for the same address replaces the old link.
     *
     * @return array{0: Invitation, 1: string} the invitation and its token, which cannot be read later
     */
    public function invite(User $actor, string $email, Role $role, Request $request): array
    {
        abort_unless($actor->role()?->governs($role), 403, 'Only an owner can do this.');

        $existing = $this->user($email);
        if ($existing && ($existing->organization_id !== $actor->organization_id || $existing->role() !== null)) {
            throw ValidationException::withMessages(['email' => ['This address is already in use.']]);
        }

        $token = Str::random(64);
        $invitation = DB::transaction(function () use ($actor, $email, $role, $token, $request) {
            $invitation = Invitation::updateOrCreate(
                ['organization_id' => $actor->organization_id, 'email' => $email],
                [
                    'role' => $role,
                    'token_hash' => hash('sha256', $token),
                    'invited_by' => $actor->id,
                    'expires_at' => now()->addDays(self::VALID_DAYS),
                ],
            );
            SecurityLogger::audit($actor, 'create', 'invitation', $invitation->id, $email, $request, ['role' => $role->value]);

            return $invitation;
        });

        return [$invitation, $token];
    }

    public function revoke(User $actor, Invitation $invitation, Request $request): void
    {
        abort_unless($actor->role()?->governs($invitation->role), 403, 'Only an owner can do this.');

        DB::transaction(function () use ($actor, $invitation, $request) {
            $invitation->delete();
            SecurityLogger::audit($actor, 'delete', 'invitation', $invitation->id, $invitation->email, $request);
        });
    }

    public function find(string $token): Invitation
    {
        return Invitation::where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->firstOr(fn () => abort(404, 'This invitation is not valid any more. Ask for a new one.'));
    }

    /** @return array{user: array, token: string, expires_at: string} */
    public function accept(string $token, string $name, string $password, Request $request): array
    {
        $user = DB::transaction(function () use ($token, $name, $password, $request) {
            $invitation = $this->find($token);
            // Works once, even for two requests at the same time.
            abort_unless(Invitation::whereKey($invitation->id)->lockForUpdate()->exists(), 404, 'This invitation is not valid any more. Ask for a new one.');

            $user = $this->user($invitation->email);
            if ($user && ($user->organization_id !== $invitation->organization_id || $user->role() !== null)) {
                throw ValidationException::withMessages(['email' => ['This address is already in use.']]);
            }

            // Somebody who was removed earlier returns to the same account.
            $user ??= new User(['email' => $invitation->email, 'organization_id' => $invitation->organization_id]);
            $user->deleted_at = null;
            $user->fill(['name' => $name, 'password' => $password])->save();

            Membership::create([
                'organization_id' => $invitation->organization_id,
                'user_id' => $user->id,
                'role' => $invitation->role,
            ]);
            $invitation->delete();
            SecurityLogger::audit($user, 'create', 'membership', $user->id, $user->email, $request, ['role' => $invitation->role->value]);

            return $user;
        });

        return $this->auth->signIn($user, $request);
    }

    private function user(string $email): ?User
    {
        return User::withTrashed()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();
    }
}
