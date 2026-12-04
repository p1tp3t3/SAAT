<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Confirming the signed-in user's password before a sensitive page.
 */
class ConfirmPasswordRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 5 password confirmations a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [5, 60];
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string'],
        ];
    }
}
