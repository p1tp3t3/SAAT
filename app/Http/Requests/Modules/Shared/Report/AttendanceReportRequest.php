<?php

namespace App\Http\Requests\Modules\Shared\Report;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the attendance report and its PDF export (all optional):
 * ?activity_id, program_id, status, method, date_from, date_to.
 */
class AttendanceReportRequest extends FormRequest
{
    use ThrottlesRequest;

    /** The PDF export: at most 10 a minute (ThrottlesRequest); the report page itself is not limited. */
    protected function rateLimit(): ?array
    {
        return $this->routeIs('admin.reports.attendance.export') ? [10, 60] : null;
    }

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
        return array_filter($this->validated(), fn ($value) => $value !== null && $value !== '');
    }
}
