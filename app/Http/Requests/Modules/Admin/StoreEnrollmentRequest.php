<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use App\Models\Enrollment;
use App\Models\Semester;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A student's enrollment for one semester: program, year level, status and (a program divided into sections) section.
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
            // (enrolled when not given)
            'status' => ['nullable', Rule::in(Enrollment::STATUSES)],
            // a program divided into sections: a section of that program and year level (optional, not an archived one)
            'section_id' => [
                'nullable',
                'integer',
                Rule::exists('program_sections', 'id')
                    ->where('program_id', (int) $this->input('program_id'))
                    ->where('year_level', (int) $this->input('year_level'))
                    ->whereNull('archived_at'),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'semester_id.in' => 'Only the current semester can be added.',
            'section_id.exists' => 'Choose a section of this program and year level (not an archived one).',
        ];
    }

    public function attributes(): array
    {
        return ['semester_id' => 'semester', 'program_id' => 'program', 'year_level' => 'year level', 'section_id' => 'section'];
    }
}
