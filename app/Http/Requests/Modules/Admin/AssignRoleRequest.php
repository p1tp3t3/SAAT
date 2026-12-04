<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;

class AssignRoleRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 30 role changes a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [30, 60];
    }

    public function rules(): array
    {
        return [
            'role' => ['required', 'exists:roles,name'],
        ];
    }
}
