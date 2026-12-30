<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => ['bail', 'required', 'string', 'email', 'max:255', $this->emailIsFree(...)],
            // bcrypt ignores everything after 72 bytes.
            'password' => ['bail', 'required', 'string', 'confirmed', 'max:72', Password::min(8)->mixedCase()->numbers()],
            'organization_name' => 'required|string|max:255',
        ];
    }

    /** Case-insensitive, and counts deleted users: their address is still taken in the table. */
    private function emailIsFree(string $attribute, string $value, Closure $fail): void
    {
        if (User::withTrashed()->whereRaw('lower(email) = ?', [$value])->exists()) {
            $fail('validation.unique')->translate();
        }
    }
}
