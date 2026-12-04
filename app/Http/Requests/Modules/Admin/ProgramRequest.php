<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create or update a program (the program being edited is the {program} route parameter).
 */
class ProgramRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 20 program saves a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [20, 60];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'program_name' => trim((string) $this->input('program_name')),
            'abbreviation' => strtoupper(trim((string) $this->input('abbreviation'))),
        ]);
    }

    public function rules(): array
    {
        $programId = $this->route('program')?->id;

        return [
            'program_name' => ['required', 'string', 'max:255', Rule::unique('program', 'program_name')->ignore($programId)],
            'abbreviation' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9][A-Z0-9 .&-]*$/', Rule::unique('program', 'abbreviation')->ignore($programId)],
        ];
    }

    public function messages(): array
    {
        return [
            'abbreviation.regex' => 'The abbreviation may only contain letters, numbers, spaces, and . & - characters.',
        ];
    }
}
