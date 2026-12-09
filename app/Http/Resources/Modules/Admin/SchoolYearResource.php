<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Resource;
use App\Models\Enrollment;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A school year on the school years page: its dates, phase (current / upcoming / ended), whether it can still be
 * edited, and its 1st and 2nd semesters. Load semesters with their enrollments count beforehand.
 *
 * @mixin SchoolYear
 */
class SchoolYearResource extends Resource
{
    /**
     * @param  int|null  $currentSemesterId  the semester whose dates include today
     */
    public function __construct(SchoolYear $schoolYear, private ?int $currentSemesterId)
    {
        parent::__construct($schoolYear);
    }

    public function toArray(Request $request): array
    {
        $current = $this->semesters->firstWhere('id', $this->currentSemesterId);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'dates' => Present::date($this->start_date).' – '.Present::date($this->end_date),
            // current = it holds the semester whose dates include today
            'phase' => $current ? 'current' : ($this->start_date->isFuture() ? 'upcoming' : 'ended'),
            // an ended school year is history and is not edited
            'editable' => $this->end_date->gte(today()),
            'current_semester' => $current?->termLabel(),
            'first' => $this->semester($this->semesters->firstWhere('term', 'first')),
            'second' => $this->semester($this->semesters->firstWhere('term', 'second')),
            // a student of both semesters counts once
            'enrolled' => Enrollment::whereIn('semester_id', $this->semesters->modelKeys())->distinct()->count('user_id'),
        ];
    }

    private function semester(?Semester $semester): ?array
    {
        return $semester ? [
            'id' => $semester->id,
            'start_date' => $semester->start_date->toDateString(),
            'end_date' => $semester->end_date->toDateString(),
            'dates' => Present::date($semester->start_date).' – '.Present::date($semester->end_date),
            'enrolled' => $semester->enrollments_count,
        ] : null;
    }
}
