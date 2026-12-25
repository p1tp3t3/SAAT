<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use App\Models\Enrollment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 20 new users a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [20, 60];
    }

    public function rules(): array
    {
        return [
            // their school or employee ID number: they sign in with it (it cannot be edited later)
            'id_number' => ['required', 'string', 'max:64', 'unique:users,id_number'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            // no password: it starts as "{ID number}-{LAST NAME}" (User::resetPassword), changed at the first sign-in
            'role' => ['required', 'exists:roles,name'],
            // only a student has a program (and a year level in the current semester)
            'program_id' => ['nullable', 'exists:program,id', 'required_if:role,Student'],
            // a staff account's colour (its activities on the calendar); empty: its role's colour
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // a Program Head monitors one or more programs
            'program_ids' => ['nullable', 'array', 'required_if:role,Program Head'],
            'program_ids.*' => ['integer', 'distinct', 'exists:program,id'],
            // a student's year level in the current semester (their enrollment)
            'year_level' => [
                'nullable',
                'integer',
                Rule::in(array_keys(Enrollment::YEAR_LEVELS)),
                Rule::requiredIf(fn () => $this->input('role') === 'Student'),
            ],
            // a student of a program divided into sections: their section in the current semester (optional), one of their
            // program and year level
            'section_id' => [
                'nullable',
                'integer',
                Rule::exists('program_sections', 'id')
                    ->where('program_id', (int) $this->input('program_id'))
                    ->where('year_level', (int) $this->input('year_level'))
                    // not archived (a student keeps theirs)
                    ->whereNull('archived_at'),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'id_number.unique' => 'This ID number is already used by another account.',
            'program_id.required_if' => 'Choose the program of this student.',
            'program_ids.required_if' => 'Choose at least one program for this Program Head.',
            'year_level.required' => 'Choose the year level of this student.',
            'section_id.exists' => 'Choose a section of this program and year level (not an archived one).',
            'color.regex' => 'Choose a colour (a hex code such as #2563eb).',
        ];
    }

    public function attributes(): array
    {
        return ['id_number' => 'ID number', 'first_name' => 'first name', 'middle_name' => 'middle name', 'last_name' => 'last name', 'program_id' => 'program', 'program_ids' => 'programs', 'year_level' => 'year level', 'section_id' => 'section'];
    }
}
