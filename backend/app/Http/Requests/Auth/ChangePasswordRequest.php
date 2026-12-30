<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'current_password' => 'bail|required|string|current_password:sanctum',
            'password' => ['bail', 'required', 'string', 'confirmed', 'max:72', 'different:current_password', Password::min(8)->mixedCase()->numbers()],
        ];
    }
}
