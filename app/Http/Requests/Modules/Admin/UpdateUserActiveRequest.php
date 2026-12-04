<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Turning an account on or off (the users list's toggle switch).
 */
class UpdateUserActiveRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 30 account switches a minute, per administrator (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [30, 60];
    }

    public function rules(): array
    {
        return [
            'active' => ['required', 'boolean'],
        ];
    }
}
