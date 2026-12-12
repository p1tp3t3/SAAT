<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Account Settings: a new password, after the current one. */
class UpdateAccountPasswordRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 5 tries a minute (guessing the current password). */
    protected function rateLimit(): ?array
    {
        return [5, 60];
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.current_password' => 'The current password is not correct.',
            'password.different' => 'Choose a new password, not the current one.',
        ];
    }

    public function attributes(): array
    {
        return ['current_password' => 'current password', 'password' => 'new password'];
    }
}
