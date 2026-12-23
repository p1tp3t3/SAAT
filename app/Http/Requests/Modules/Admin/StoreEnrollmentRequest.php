<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use App\Models\Enrollment;
use App\Models\Semester;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A student's enrollment for one semester: program, year level and status.
 */
class StoreEnrollmentRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 30 enrollment saves a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [30, 60];
    }

    public function rules(): array
    {
        return [
            // the current semester only (also again, for a student who shifts); enrollments are only added
            'semester_id' => ['required', 'integer', Rule::in([Semester::current()?->id])],
            'program_id' => ['required', 'integer', 'exists:program,id'],
            'year_level' => ['required', 'integer', Rule::in(array_keys(Enrollment::YEAR_LEVELS))],
            'status' => ['required', Rule::in(Enrollment::STATUSES)],
        ];
    }

    public function messages(): array
    {
        return ['semester_id.in' => 'Only the current semester can be added.'];
    }

    public function attributes(): array
    {
        return ['semester_id' => 'semester', 'program_id' => 'program', 'year_level' => 'year level'];
    }
}
