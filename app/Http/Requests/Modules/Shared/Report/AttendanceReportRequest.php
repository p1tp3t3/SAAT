<?php

namespace App\Http\Requests\Modules\Shared\Report;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the attendance report (all optional): ?activity_id, program_id, status, method, and the period
 * (App\Support\TermFilter: ?school_year, ?semester, or ?period=dates with date_from, date_to).
 */
class AttendanceReportRequest extends FormRequest
{
    public const STATUSES = ['present', 'late', 'absent'];

    public const METHODS = ['geofence', 'manual'];

    public function rules(): array
    {
        return [
            'activity_id' => ['nullable', 'integer', 'exists:activities,id'],
            'program_id' => ['nullable', 'integer', 'exists:program,id'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'method' => ['nullable', Rule::in(self::METHODS)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }

    public function attributes(): array
    {
        return ['activity_id' => 'activity', 'program_id' => 'program', 'date_from' => 'start date', 'date_to' => 'end date'];
    }

    /** The filters that were given (empty ones left out). */
    public function filters(): array
    {
        $filters = array_filter($this->validated(), fn ($value) => $value !== null && $value !== '');

        // the ids as numbers (the filter bar matches them to its options)
        foreach (['activity_id', 'program_id'] as $key) {
            if (isset($filters[$key])) {
                $filters[$key] = (int) $filters[$key];
            }
        }

        return $filters;
    }
}
