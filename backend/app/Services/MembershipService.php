<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MembershipService
{
    /**
     * Nobody can change their own role, so whoever demotes an owner remains one:
     * an organization always keeps at least one owner.
     */
    public function changeRole(User $actor, string $userId, Role $role, Request $request): Membership
    {
        return DB::transaction(function () use ($actor, $userId, $role, $request) {
            // Serializes role changes, otherwise two owners could demote each other.
            Organization::whereKey($actor->organization_id)->lockForUpdate()->firstOrFail();

            $target = $this->members($actor)->where('user_id', $userId)->firstOrFail();
            $actorRole = $actor->role();

            abort_if($target->user_id === $actor->id, 403, 'You cannot change your own role.');
            abort_unless(
                $actorRole?->governs($target->role) && $actorRole->governs($role),
                403,
                'Only an owner can do this.',
            );

            if ($target->role !== $role) {
                $previous = $target->role;
                $target->update(['role' => $role]);

                SecurityLogger::audit($actor, 'update', 'membership', $target->user_id, $target->user->email, $request, [
                    'role' => ['from' => $previous->value, 'to' => $role->value],
                ]);
            }

            return $target;
        });
    }

    /** Takes the access away at once. The account stays, because records refer to it. */
    public function remove(User $actor, string $userId, Request $request): void
    {
        DB::transaction(function () use ($actor, $userId, $request) {
            Organization::whereKey($actor->organization_id)->lockForUpdate()->firstOrFail();

            $target = $this->members($actor)->where('user_id', $userId)->firstOrFail();

            abort_if($target->user_id === $actor->id, 403, 'You cannot remove yourself.');
            abort_unless($actor->role()?->governs($target->role), 403, 'Only an owner can do this.');

            $target->delete();
            foreach ($target->user->tokens()->get() as $token) {
                $token->delete();
                UserSession::where('token_id', (string) $token->id)->update(['is_active' => false]);
            }
            SecurityLogger::audit($actor, 'delete', 'membership', $target->user_id, $target->user->email, $request);
        });
    }

    /** Memberships of the actor's organization; deleted users are left out. */
    public function members(User $actor)
    {
        return Membership::where('organization_id', $actor->organization_id)
            ->whereHas('user', fn ($q) => $q->where('organization_id', $actor->organization_id))
            ->with('user:id,name,email,last_login_at');
    }
}
