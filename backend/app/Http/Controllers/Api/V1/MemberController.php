<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Services\MembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MemberController extends Controller
{
    use ParsesFilters;

    public function __construct(private readonly MembershipService $memberships) {}

    public function index(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->limitOffset($request);
        $query = $this->memberships->members($request->user());
        $total = (clone $query)->count();

        $members = $query->orderBy('created_at')->orderBy('id')->skip($offset)->take($limit)->get();

        return $this->ok(['members' => $members->map($this->present(...)), 'total' => $total]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['role' => ['required', Rule::enum(Role::class)]]);

        return $this->ok($this->present(
            $this->memberships->changeRole($request->user(), $id, Role::from($data['role']), $request),
        ));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->memberships->remove($request->user(), $id, $request);

        return $this->ok(null);
    }

    private function present(Membership $membership): array
    {
        return [
            'id' => $membership->user_id,
            'name' => $membership->user->name,
            'email' => $membership->user->email,
            'last_login_at' => $membership->user->last_login_at,
            'role' => $membership->role,
            'joined_at' => $membership->created_at,
        ];
    }
}
