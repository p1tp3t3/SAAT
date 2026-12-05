<?php

namespace App\Http\Requests\Modules\Shared\Report;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the activities report (all optional): ?status, organizer_id (administrators only).
 */
class ActivityReportRequest extends FormRequest
{
    public const STATUSES = ['pending', 'active', 'completed', 'cancelled'];

    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'organizer_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    public function attributes(): array
    {
        return ['organizer_id' => 'activity organizer'];
    }
}
