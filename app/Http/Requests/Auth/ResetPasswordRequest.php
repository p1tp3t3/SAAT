<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * New password from the "reset password" email link.
 */
class ResetPasswordRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 5 password resets a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [5, 60];
    }

    public function rules(): array
    {
        return [
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }
}
