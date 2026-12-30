<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class AcceptInvitationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'token' => 'required|string|size:64',
            'name' => 'required|string|max:255',
            // The same rules as for registration.
            'password' => ['bail', 'required', 'string', 'confirmed', 'max:72', Password::min(8)->mixedCase()->numbers()],
        ];
    }
}
