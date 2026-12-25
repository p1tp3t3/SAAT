<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Enrollment;
use Illuminate\Http\Request;

/**
 * One semester of a student's enrollment history on their profile (and their report): the semester, whether it is
 * the current one, the program, year level and status. Load semester.schoolYear and program beforehand.
 *
 * @mixin Enrollment
 */
class EnrollmentHistoryResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'semester' => $this->semester?->label(),
            'is_current' => (bool) $this->semester?->isCurrent(),
            'program' => $this->program?->abbreviation,
            'year_level' => Enrollment::yearLevelLabel($this->year_level),
            'section' => $this->section?->name,
            'status' => $this->status,
        ];
    }
}
