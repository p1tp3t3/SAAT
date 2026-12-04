<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;

class PasswordResetLinkRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 3 password reset emails in 10 minutes, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [3, 600];
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
        ];
    }
}
