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

    /** Made a student here (not one already): their program and year level are chosen, as their enrollment. */
    private function becomesStudent(): bool
    {
        return $this->input('role') === 'Student' && ! $this->route('user')?->hasRole('Student');
    }

    public function rules(): array
    {
        return [
            // the name and the ID number are set when the account is created and cannot be edited (not taken here)
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->route('user')?->id)],
            'role' => ['required', 'exists:roles,name'],
            // no password here: an administrator resets it instead (UserController::resetPassword)
            // made a student here: their program (a student already: changed with Add Enrollment, not here)
            'program_id' => ['nullable', 'exists:program,id', Rule::requiredIf(fn () => $this->becomesStudent())],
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
                Rule::requiredIf(fn () => $this->becomesStudent()),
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
                    ->where(fn ($sections) => $sections->whereNull('archived_at')->orWhere('id', (int) $this->route('user')?->currentEnrollment?->program_section_id)),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'program_id.required' => 'Choose the program of this student.',
            'program_ids.required_if' => 'Choose at least one program for this Program Head.',
            'year_level.required' => 'Choose the year level of this student.',
            'section_id.exists' => 'Choose a section of this program and year level (not an archived one).',
            'color.regex' => 'Choose a colour (a hex code such as #2563eb).',
        ];
    }

    public function attributes(): array
    {
        return ['program_id' => 'program', 'program_ids' => 'programs', 'year_level' => 'year level', 'section_id' => 'section'];
    }
}
