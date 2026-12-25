<?php

namespace App\Support;

use App\Http\Resources\Modules\Shared\SchoolYearOptionResource;
use App\Models\ActivitySchedule;
use App\Models\Enrollment;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The period a list or report covers (the School Year / Semester dropdowns, and the report filter's period):
 * - a school year, or one of its semesters: ?school_year=<id>, ?semester=<id>
 * - a date range: ?period=dates&date_from=Y-m-d&date_to=Y-m-d (either end may be left open)
 * Activities count when one of their days falls in it; students when they are enrolled in it (their enrollment of
 * that semester, of either semester of the school year, or of a semester the date range overlaps).
 * Nothing picked: everything, as before.
 */
class TermFilter
{
    private function __construct(public ?SchoolYear $schoolYear, public ?Semester $semester, public ?Carbon $dateFrom = null, public ?Carbon $dateTo = null) {}

    public static function fromRequest(Request $request): self
    {
        // a date range (its school year / semester left out)
        if ($request->input('period') === 'dates') {
            $date = function (string $key) use ($request): ?Carbon {
                $value = (string) $request->input($key, '');
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                    return null;
                }
                try {
                    return Carbon::createFromFormat('Y-m-d', $value);
                } catch (\Throwable) {
                    return null;
                }
            };
            $from = $date('date_from')?->startOfDay();
            $to = $date('date_to')?->endOfDay();
            if ($from && $to && $to->lt($from)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }

            return new self(null, null, $from, $to);
        }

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
        return $this->schoolYear !== null || $this->dates();
    }

    /** A date range was picked (not a school year / semester). */
    public function dates(): bool
    {
        return $this->dateFrom !== null || $this->dateTo !== null;
    }

    /** The first and last day it covers (an open end of a date range: null). */
    public function from(): ?Carbon
    {
        return $this->dates() ? $this->dateFrom?->copy() : ($this->semester ?? $this->schoolYear)?->start_date?->copy()->startOfDay();
    }

    public function to(): ?Carbon
    {
        return $this->dates() ? $this->dateTo?->copy() : ($this->semester ?? $this->schoolYear)?->end_date?->copy()->endOfDay();
    }

    /** How to name it: "1st Semester, SY 2026-2027", "SY 2026-2027", "Aug 01, 2026 - Aug 31, 2026", or null. */
    public function label(): ?string
    {
        if ($this->dates()) {
            return ($this->dateFrom?->format('M d, Y') ?? 'The beginning').' - '.($this->dateTo?->format('M d, Y') ?? 'today');
        }

        return $this->semester ? $this->semester->label() : ($this->schoolYear ? 'SY '.$this->schoolYear->name : null);
    }

    /** The semesters it covers (the one picked, every semester of the school year, or those the date range overlaps). */
    public function semesterIds(): array
    {
        if ($this->dates()) {
            return Semester::query()
                ->when($this->dateTo, fn ($query, $to) => $query->whereDate('start_date', '<=', $to->toDateString()))
                ->when($this->dateFrom, fn ($query, $from) => $query->whereDate('end_date', '>=', $from->toDateString()))
                ->pluck('id')
                ->all();
        }
        if ($this->semester) {
            return [$this->semester->id];
        }

        return $this->schoolYear ? $this->schoolYear->semesters->pluck('id')->all() : [];
    }

    /** Activities with a day in it (a query). */
    public function activities(Builder $query): Builder
    {
        return $query->when($this->active(), fn ($activities) => $activities->whereHas('activityDays', fn ($days) => $days
            ->when($this->from(), fn ($days, $from) => $days->whereDate('date', '>=', $from->toDateString()))
            ->when($this->to(), fn ($days, $to) => $days->whereDate('date', '<=', $to->toDateString()))));
    }

    /** These activities, with only their days in it counted in the rates (ActivitySchedule::countWithin). */
    public function countIn(Collection $activities): Collection
    {
        return $activities->each(fn (ActivitySchedule $activity) => $activity->countWithin($this->from()?->toDateString(), $this->to()?->toDateString()));
    }

    /** Activities with a day in it, only those days counted (a loaded list: their schedules loaded). */
    public function filterActivities(Collection $activities): Collection
    {
        if (! $this->active()) {
            return $activities;
        }
        $from = $this->from()?->toDateString() ?? '0000-00-00';
        $to = $this->to()?->toDateString() ?? '9999-12-31';

        return $this->countIn($activities->filter(fn (ActivitySchedule $activity) => collect($activity->dayDates())->contains(fn (string $date) => $date >= $from && $date <= $to))->values());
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

    /** A student's section (id) in the semester picked, else in the current semester (null: none). */
    public function sectionOf(User $student): ?int
    {
        if ($this->semester) {
            $id = $student->relationLoaded('enrollments')
                ? $student->enrollments->where('semester_id', $this->semester->id)->sortByDesc('id')->first()?->program_section_id
                : $student->enrollments()->where('semester_id', $this->semester->id)->latest('id')->value('program_section_id');

            return $id === null ? null : (int) $id;
        }

        $id = $student->currentEnrollment?->program_section_id;

        return $id === null ? null : (int) $id;
    }

    /** Attendance records whose check-in is in it (a query). */
    public function attendances(Builder $query): Builder
    {
        return $query->when($this->active(), fn ($attendances) => $attendances->timedInBetween($this->from(), $this->to()));
    }

    /**
     * For the page: every school year with its semesters (newest first), and what is picked:
     * ['schoolYears' => [{ id, name, semesters: [{ id, label }] }], 'selectedSchoolYear' => ?id, 'selectedSemester' => ?id,
     *  'selectedPeriod' => 'term'|'dates', 'selectedDateFrom' => ?Y-m-d, 'selectedDateTo' => ?Y-m-d].
     */
    public function props(): array
    {
        return [
            'schoolYears' => SchoolYearOptionResource::many(
                SchoolYear::with(['semesters' => fn ($semesters) => $semesters->orderBy('start_date')])->orderByDesc('start_date')->get()
            ),
            'selectedSchoolYear' => $this->schoolYear?->id,
            'selectedSemester' => $this->semester?->id,
            'selectedPeriod' => $this->dates() ? 'dates' : 'term',
            'selectedDateFrom' => $this->dateFrom?->toDateString(),
            'selectedDateTo' => $this->dateTo?->toDateString(),
        ];
    }
}
