<?php

namespace App\Http\Requests\Modules\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Filters of the users list (optional): ?role=<role name>, ?status=active|inactive (can sign in or not).
 */
class UserIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'role' => ['nullable', 'string', 'exists:roles,name'],
            'status' => ['nullable', 'in:active,inactive'],
        ];
    }
}
