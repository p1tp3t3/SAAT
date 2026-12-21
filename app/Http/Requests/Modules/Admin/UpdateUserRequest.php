<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use App\Models\Enrollment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 30 user edits a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [30, 60];
    }

    public function rules(): array
    {
        return [
            // the name and the ID number are set when the account is created and cannot be edited (not taken here)
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->route('user')?->id)],
            'role' => ['required', 'exists:roles,name'],
            // no password here: an administrator resets it instead (UserController::resetPassword)
            // a student always has a program
            'program_id' => ['nullable', 'exists:program,id', 'required_if:role,Participant'],
            // a staff account's colour (its activities on the calendar); empty: its role's colour
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // a Program Head monitors one or more programs
            'program_ids' => ['nullable', 'array', 'required_if:role,Program Head'],
            'program_ids.*' => ['integer', 'distinct', 'exists:program,id'],
            // a participant's year level in the current semester (their enrollment)
            'year_level' => [
                'nullable',
                'integer',
                Rule::in(array_keys(Enrollment::YEAR_LEVELS)),
                Rule::requiredIf(fn () => $this->input('role') === 'Participant'),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'program_id.required_if' => 'Choose the program of this student.',
            'program_ids.required_if' => 'Choose at least one program for this Program Head.',
            'year_level.required' => 'Choose the year level of this student.',
            'color.regex' => 'Choose a colour (a hex code such as #2563eb).',
        ];
    }

    public function attributes(): array
    {
        return ['program_id' => 'program', 'program_ids' => 'programs', 'year_level' => 'year level'];
    }
}
