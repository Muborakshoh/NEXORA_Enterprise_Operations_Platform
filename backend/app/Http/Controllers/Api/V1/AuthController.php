<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    use ParsesFilters;

    public function __construct(private readonly AuthService $auth) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        return $this->ok($this->auth->register($request->validated(), $request))->setStatusCode(201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        return $this->ok($this->auth->login(
            $request->validated('email'),
            $request->validated('password'),
            $request,
        ));
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request->user(), $request);

        return $this->ok(['message' => 'Logged out successfully']);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $this->auth->rename($request->user(), $request->validate(['name' => 'required|string|max:255'])['name'], $request);

        return $this->ok($this->auth->profile($request->user()));
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $this->auth->changePassword($request->user(), $request->validated('password'), $request);

        return $this->ok(null);
    }

    public function user(Request $request): JsonResponse
    {
        return $this->ok($this->auth->profile($request->user()));
    }
}
