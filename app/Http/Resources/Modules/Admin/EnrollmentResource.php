<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Resource;
use App\Models\Enrollment;
use Illuminate\Http\Request;

/**
 * One semester of a student's enrollment history: the semester, program, year level and status.
 * Load semester.schoolYear and program beforehand.
 *
 * @mixin Enrollment
 */
class EnrollmentResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'semester_id' => $this->semester_id,
            'semester' => $this->semester->label(),
            'is_current' => $this->semester->isCurrent(),
            'program_id' => $this->program_id,
            'program' => $this->program->abbreviation,
            'year_level' => $this->year_level,
            'year_level_label' => Enrollment::yearLevelLabel($this->year_level),
            'section' => $this->section?->name,
            'status' => $this->status,
        ];
    }
}
