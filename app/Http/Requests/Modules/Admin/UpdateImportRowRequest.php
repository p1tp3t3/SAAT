<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Fixes one user in a previewed import before it is committed.
 */
class UpdateImportRowRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 60 import row edits a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [60, 60];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id_number' => trim((string) $this->input('id_number')),
            'first_name' => trim((string) $this->input('first_name')),
            'middle_name' => trim((string) $this->input('middle_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'suffix' => trim((string) $this->input('suffix')),
            'email' => strtolower(trim((string) $this->input('email'))),
            'program' => strtoupper(trim((string) $this->input('program'))),
            'section' => strtoupper(trim((string) $this->input('section'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'id_number' => ['required', 'string', 'max:64'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'program' => ['required', 'string', 'max:32', 'exists:program,abbreviation'],
            'year_level' => ['required', 'integer', 'between:1,4'],
            // the section, for a program divided into sections (checked with the row: UserImportService)
            'section' => ['nullable', 'string', 'max:32'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id_number' => 'ID number',
            'first_name' => 'first name',
            'middle_name' => 'middle name',
            'last_name' => 'last name',
            'year_level' => 'year level',
        ];
    }
}
