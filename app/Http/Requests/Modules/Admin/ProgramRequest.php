<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use App\Models\Enrollment;
use App\Models\ProgramSection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create or update a program (the program being edited is the {program} route parameter). has_sections: its students
 * are divided into sections; sections: [{id (a saved one), year_level, name}], the sections of each year level (only
 * with has_sections; a saved one left out is removed, unless students or activities use it).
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
            'has_sections' => $this->boolean('has_sections'),
            'sections' => collect(is_array($this->input('sections')) ? $this->input('sections') : [])
                ->filter(fn ($section) => is_array($section))
                ->map(fn (array $section) => [...$section, 'name' => strtoupper(trim((string) ($section['name'] ?? '')))])
                ->values()
                ->all(),
        ]);
    }

    public function attributes(): array
    {
        return ['sections.*.name' => 'section name', 'sections.*.year_level' => 'year level'];
    }

    public function rules(): array
    {
        $programId = $this->route('program')?->id;

        return [
            'program_name' => ['required', 'string', 'max:255', Rule::unique('program', 'program_name')->ignore($programId)],
            'abbreviation' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9][A-Z0-9 .&-]*$/', Rule::unique('program', 'abbreviation')->ignore($programId)],
            'has_sections' => ['boolean'],
            'sections' => ['array', 'max:200'],
            'sections.*.id' => ['nullable', 'integer', Rule::exists('program_sections', 'id')->where('program_id', $programId ?? 0)],
            'sections.*.year_level' => ['required', 'integer', Rule::in(array_keys(Enrollment::YEAR_LEVELS))],
            'sections.*.archived' => ['nullable', 'boolean'],
            'sections.*.name' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9][A-Z0-9 .-]*$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'abbreviation.regex' => 'The abbreviation may only contain letters, numbers, spaces, and . & - characters.',
            'sections.*.name.required' => 'Give every section a name (e.g. A).',
            'sections.*.name.regex' => 'A section name may only contain letters, numbers, spaces, and . - characters.',
            'sections.*.name.max' => 'A section name may not be longer than 32 characters.',
        ];
    }

    /**
     * The sections of a year level have different names, a program divided into sections has some, and a saved section
     * that students or activities use is kept.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->boolean('has_sections') || $validator->errors()->hasAny(['sections', 'sections.*'])) {
                    return;
                }
                $sections = collect($this->input('sections'));

                foreach ($sections->groupBy('year_level') as $level => $named) {
                    if ($named->pluck('name')->duplicates()->isNotEmpty()) {
                        $validator->errors()->add('sections', Enrollment::yearLevelLabel((int) $level).' has two sections with the same name.');
                    }
                }
                if ($sections->isEmpty()) {
                    $validator->errors()->add('sections', 'Add the sections of at least one year level (e.g. A and B), or turn sectioning off.');
                }

                $program = $this->route('program');
                if ($program) {
                    $kept = $sections->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();
                    $program->sections()->whereKeyNot($kept)->get()
                        ->filter(fn (ProgramSection $section) => $section->inUse())
                        ->each(fn (ProgramSection $section) => $validator->errors()->add('sections', "Section {$section->code()} has students or activities, so it cannot be removed: archive it instead."));
                }
            },
        ];
    }
}
