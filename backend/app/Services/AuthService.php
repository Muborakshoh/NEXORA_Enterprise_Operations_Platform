<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

class AuthService
{
    /**
     * Creates the organization, its first user and a token, or nothing at all.
     *
     * @param  array{name: string, email: string, password: string, organization_name: string}  $data
     * @return array{user: User, token: string, expires_at: string}
     */
    public function register(array $data, Request $request): array
    {
        try {
            [$user, $token] = DB::transaction(function () use ($data) {
                $organization = Organization::create([
                    'name' => $data['organization_name'],
                    'slug' => $this->slug($data['organization_name']),
                ]);

                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'organization_id' => $organization->id,
                    'last_login_at' => now(),
                ]);

                return [$user, $this->issueToken($user)];
            });
        } catch (UniqueConstraintViolationException) {
            // Two simultaneous registrations passed validation; the other one won.
            throw ValidationException::withMessages(['email' => [__('validation.unique', ['attribute' => 'email'])]]);
        }

        return $this->signedIn($user, $token, $request);
    }

    /**
     * @return array{user: User, token: string, expires_at: string}
     */
    public function login(string $email, string $password, Request $request): array
    {
        // Accounts created before addresses were normalized may contain capitals.
        $user = User::whereRaw('lower(email) = ?', [mb_strtolower($email)])
            ->orderByRaw('email = ? desc', [$email])
            ->first();

        if (! $user) {
            // Same work as checking a password, so timing does not reveal which accounts exist.
            Hash::make($password);
            Log::warning('Failed sign-in for an unknown account.', ['ip' => $request->ip()]);
            $this->rejectCredentials();
        }

        if (! Hash::check($password, $user->password)) {
            // After the response, for the same reason.
            defer(fn () => SecurityLogger::loginFailed($user, $request))->always();
            $this->rejectCredentials();
        }

        $user->update(['last_login_at' => now()]);

        return $this->signedIn($user, $this->issueToken($user), $request);
    }

    public function logout(User $user, Request $request): void
    {
        $token = $user->currentAccessToken();

        $token->delete();
        SecurityLogger::signedOut($user, (string) $token->id, $request);
    }

    private function issueToken(User $user): NewAccessToken
    {
        return $user->createToken('auth_token', ['*'], now()->addMinutes(config('sanctum.expiration')));
    }

    private function signedIn(User $user, NewAccessToken $token, Request $request): array
    {
        SecurityLogger::signedIn($user, (string) $token->accessToken->id, $request);

        return [
            'user' => $user->refresh(),
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at->toIso8601String(),
        ];
    }

    private function rejectCredentials(): never
    {
        throw ValidationException::withMessages([
            'email' => ['The provided credentials are incorrect.'],
        ]);
    }

    /** Always suffixed: organizations may share a name, and a clash would reveal another tenant. */
    private function slug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 200, '') ?: 'organization';

        return $base.'-'.Str::lower(Str::random(8));
    }
}
