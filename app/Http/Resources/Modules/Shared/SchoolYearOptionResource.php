<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\SchoolYear;
use App\Models\Semester;
use Illuminate\Http\Request;

/**
 * A school year in the school year / semester dropdowns of the lists (App\Support\TermFilter): its name and its
 * semesters. Load semesters (ordered by start date) beforehand.
 *
 * @mixin SchoolYear
 */
class SchoolYearOptionResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => 'SY '.$this->name,
            'semesters' => $this->semesters->map(fn (Semester $semester) => ['id' => $semester->id, 'label' => $semester->termLabel()])->values()->all(),
        ];
    }
}
