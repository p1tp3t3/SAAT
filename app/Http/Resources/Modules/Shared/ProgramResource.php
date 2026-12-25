<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Program;
use Illuminate\Http\Request;

/**
 * A program: id, name and abbreviation (pickers, a user's or an activity's programs), whether it is divided into sections
 * and, when loaded, its sections.
 *
 * @mixin Program
 */
class ProgramResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'program_name' => $this->program_name,
            'abbreviation' => $this->abbreviation,
            // divided into sections: its sections, when they were loaded (forms that pick a section)
            'has_sections' => (bool) $this->has_sections,
            'sections' => $this->when($this->resource->relationLoaded('sections'), fn () => $this->sections->map(fn ($section) => [
                'id' => $section->id,
                'year_level' => $section->year_level,
                'name' => $section->name,
                // archived: kept by those who have it, but not given to anyone new
                'archived' => $section->archived_at !== null,
                // (the program form: in use, so archived instead of removed)
                ...(array_key_exists('in_use', $section->getAttributes()) ? ['in_use' => (bool) $section->in_use] : []),
            ])->values()->all()),
        ];
    }
}
