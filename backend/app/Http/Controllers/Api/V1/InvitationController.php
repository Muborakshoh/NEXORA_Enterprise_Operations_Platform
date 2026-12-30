<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptInvitationRequest;
use App\Models\Invitation;
use App\Services\InvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InvitationController extends Controller
{
    use ParsesFilters;

    public function __construct(private readonly InvitationService $invitations) {}

    public function index(Request $request): JsonResponse
    {
        $query = Invitation::where('organization_id', $request->user()->organization_id)->with('inviter:id,name');

        return $this->page($request, $query->orderByDesc('created_at'), 'invitations');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|string|email|max:255',
            'role' => ['required', Rule::enum(Role::class)],
        ]);

        [$invitation, $token] = $this->invitations->invite(
            $request->user(), mb_strtolower($data['email']), Role::from($data['role']), $request,
        );

        // The only time that the token leaves the server.
        return $this->ok($invitation->toArray() + ['token' => $token], 201);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->invitations->revoke($request->user(), $this->orgModel($request, Invitation::class, $id), $request);

        return $this->ok(null);
    }

    /** For somebody without an account: what the link is for. A POST keeps the token out of access logs. */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => 'required|string|size:64']);
        $invitation = $this->invitations->find($data['token']);

        return $this->ok([
            'email' => $invitation->email,
            'role' => $invitation->role,
            'organization_name' => $invitation->organization->name,
        ]);
    }

    public function accept(AcceptInvitationRequest $request): JsonResponse
    {
        return $this->ok($this->invitations->accept(
            $request->validated('token'),
            $request->validated('name'),
            $request->validated('password'),
            $request,
        ), 201);
    }
}
