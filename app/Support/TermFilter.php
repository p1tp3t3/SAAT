<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Enrollment;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The School Year / Semester dropdowns of the lists (?school_year=<id>, ?semester=<id>): narrows a list to a school
 * year, or one of its semesters. Activities count when one of their days falls in it; students when they are
 * enrolled in it (their enrollment of that semester, or of either semester of the school year).
 * Neither picked: everything, as before.
 */
class TermFilter
{
    private function __construct(public ?SchoolYear $schoolYear, public ?Semester $semester) {}

    public static function fromRequest(Request $request): self
    {
        $schoolYear = $request->integer('school_year') ? SchoolYear::with('semesters')->find($request->integer('school_year')) : null;
        $semester = $request->integer('semester') ? Semester::with('schoolYear')->find($request->integer('semester')) : null;

        // a semester of another school year than the one picked is ignored
        if ($semester && $schoolYear && $semester->school_year_id !== $schoolYear->id) {
            $semester = null;
        }

        return new self($semester?->schoolYear ?? $schoolYear, $semester);
    }

    public function active(): bool
    {
        return $this->schoolYear !== null;
    }

    /** The first and last day it covers. */
    public function from(): ?Carbon
    {
        return ($this->semester ?? $this->schoolYear)?->start_date?->copy()->startOfDay();
    }

    public function to(): ?Carbon
    {
        return ($this->semester ?? $this->schoolYear)?->end_date?->copy()->endOfDay();
    }

    /** The semesters it covers (the one picked, or every semester of the school year). */
    public function semesterIds(): array
    {
        if ($this->semester) {
            return [$this->semester->id];
        }

        return $this->schoolYear ? $this->schoolYear->semesters->pluck('id')->all() : [];
    }

    /** Activities with a day in it (a query). */
    public function activities(Builder $query): Builder
    {
        return $query->when($this->active(), fn ($activities) => $activities->whereHas('schedules', fn ($days) => $days
            ->whereDate('date', '>=', $this->from()->toDateString())
            ->whereDate('date', '<=', $this->to()->toDateString())));
    }

    /** Activities with a day in it (a loaded list: their schedules loaded). */
    public function filterActivities(Collection $activities): Collection
    {
        if (! $this->active()) {
            return $activities;
        }
        $from = $this->from()->toDateString();
        $to = $this->to()->toDateString();

        return $activities->filter(fn (Activity $activity) => collect($activity->dayDates())->contains(fn (string $date) => $date >= $from && $date <= $to))->values();
    }

    /** Students enrolled in it (a query). */
    public function students(Builder $query): Builder
    {
        return $query->when($this->active(), fn ($users) => $users->whereHas('enrollments', fn ($enrollments) => $enrollments->whereIn('semester_id', $this->semesterIds())));
    }

    /** Students enrolled in it (a loaded list). */
    public function filterStudents(Collection $students): Collection
    {
        if (! $this->active()) {
            return $students;
        }
        $enrolled = Enrollment::whereIn('semester_id', $this->semesterIds())->whereIn('user_id', $students->pluck('id'))->pluck('user_id')->flip();

        return $students->filter(fn (User $student) => $enrolled->has($student->id))->values();
    }

    /**
     * A student's year level for the Year Level dropdown: in the semester picked, else in the current semester.
     */
    public function yearLevelOf(User $student): ?int
    {
        if ($this->semester) {
            $level = $student->relationLoaded('enrollments')
                ? $student->enrollments->firstWhere('semester_id', $this->semester->id)?->year_level
                : $student->enrollments()->where('semester_id', $this->semester->id)->value('year_level');

            return $level === null ? null : (int) $level;
        }

        $level = $student->currentEnrollment?->year_level;

        return $level === null ? null : (int) $level;
    }

    /** Attendance records whose check-in is in it (a query). */
    public function attendances(Builder $query): Builder
    {
        return $query->when($this->active(), fn ($attendances) => $attendances
            ->where('check_in_time', '>=', $this->from())
            ->where('check_in_time', '<=', $this->to()));
    }

    /**
     * For the page: every school year with its semesters (newest first), and what is picked:
     * ['schoolYears' => [{ id, name, semesters: [{ id, label }] }], 'selectedSchoolYear' => ?id, 'selectedSemester' => ?id].
     */
    public function props(): array
    {
        return [
            'schoolYears' => SchoolYear::with(['semesters' => fn ($semesters) => $semesters->orderBy('start_date')])
                ->orderByDesc('start_date')
                ->get()
                ->map(fn (SchoolYear $year) => [
                    'id' => $year->id,
                    'name' => 'SY '.$year->name,
                    'semesters' => $year->semesters->map(fn (Semester $semester) => ['id' => $semester->id, 'label' => $semester->termLabel()])->values(),
                ])
                ->values(),
            'selectedSchoolYear' => $this->schoolYear?->id,
            'selectedSemester' => $this->semester?->id,
        ];
    }
}
