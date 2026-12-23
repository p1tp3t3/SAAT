<?php

namespace App\Http\Requests\Modules\Shared\Report;

use App\Models\Enrollment;
use App\Models\ReportFilter;
use App\Models\Semester;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A new saved report filter (Generate Report: administrators, activity organizers and program heads): an optional name, the type of
 * report, its period (a date range, or a school year and optionally one of its semesters) and optionally a program
 * (a program head: one they head).
 */
class StoreReportFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole(['Administrator', 'Activity Organizer', 'Program Head']);
    }

    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:100'],
            // the user's own types (an administrator: users, logs; the others: attendance)
            'type' => ['required', Rule::in(array_keys(ReportFilter::typesFor($this->user())))],
            'period' => ['required', Rule::in(['dates', 'term'])],
            'date_from' => ['required_if:period,dates', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['required_if:period,dates', 'nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'school_year' => ['required_if:period,term', 'nullable', 'integer', 'exists:school_years,id'],
            'semester' => ['nullable', 'integer', 'exists:semesters,id'],
            'program_id' => ['nullable', 'integer', 'exists:program,id'],
            // an administrator's reports: by role
            'role' => ['nullable', Rule::in(ReportFilter::ROLES)],
            // and for students, a year level
            'year_level' => ['nullable', 'integer', Rule::in(array_keys(Enrollment::YEAR_LEVELS))],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            // a semester of the school year picked
            if ($this->input('period') === 'term' && $this->filled('semester') && $this->filled('school_year')
                && (int) Semester::whereKey($this->integer('semester'))->value('school_year_id') !== $this->integer('school_year')) {
                $validator->errors()->add('semester', 'Choose a semester of the school year picked.');
            }

            // a program head: one of the programs they head
            $user = $this->user();
            if ($this->filled('program_id') && ! $user->hasRole(['Activity Organizer', 'Administrator']) && ! in_array($this->integer('program_id'), $user->headedProgramIds())) {
                $validator->errors()->add('program_id', 'Choose one of the programs you head.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'date_from.required_if' => 'Choose the first day of the period.',
            'date_to.required_if' => 'Choose the last day of the period.',
            'date_to.after_or_equal' => 'The last day must be on or after the first day.',
            'school_year.required_if' => 'Choose the school year.',
        ];
    }

    /** The filter's columns. */
    public function filter(): array
    {
        $term = $this->input('period') === 'term';
        $admin = array_key_exists((string) $this->input('type'), ReportFilter::ADMIN_TYPES);

        return [
            'name' => $this->filled('name') ? trim($this->input('name')) : null,
            'type' => $this->input('type'),
            'period' => $this->input('period'),
            'date_from' => $term ? null : $this->input('date_from'),
            'date_to' => $term ? null : $this->input('date_to'),
            // a semester is of its school year: the school year is kept only for a whole school year
            'school_year_id' => $term && ! $this->filled('semester') ? $this->integer('school_year') : null,
            'semester_id' => $term && $this->filled('semester') ? $this->integer('semester') : null,
            // an administrator's reports are by role, the others by program
            // (an administrator's: a program only for program heads and students)
            'program_id' => $admin && ! in_array($this->input('role'), ReportFilter::PROGRAM_ROLES, true) ? null : ($this->integer('program_id') ?: null),
            'role' => $admin ? ($this->input('role') ?: null) : null,
            'year_level' => $admin && $this->input('role') === ReportFilter::YEAR_LEVEL_ROLE ? ($this->integer('year_level') ?: null) : null,
        ];
    }
}
