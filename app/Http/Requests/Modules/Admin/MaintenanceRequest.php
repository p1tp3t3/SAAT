<?php

namespace App\Http\Requests\Modules\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Maintenance mode (Settings): enabled; when on, optionally a reason (the users are told), when it starts (empty or
 * past: now) and when it ends (after it starts, in the future; empty: until it is turned off).
 */
class MaintenanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole('Administrator');
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            // rich text (HTML) from the text editor
            'reason' => ['nullable', 'string', 'max:10000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:now', 'after:starts_at'],
        ];
    }

    public function messages(): array
    {
        return [
            'ends_at.after' => 'The end must be after the start, and in the future.',
        ];
    }

    public function attributes(): array
    {
        return ['starts_at' => 'start', 'ends_at' => 'end'];
    }
}
