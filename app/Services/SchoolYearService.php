<?php

namespace App\Services;

use App\Models\SchoolYear;
use App\Models\Semester;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * School years are not added by hand. The system keeps the school year that covers today plus the next one
 * (so its semester dates can be set ahead of time); when a school year ends, the following one is added
 * (repeatedly, if the system was not used for a while).
 *
 * A new school year starts the day after the previous one ends and lasts a year:
 * 1st semester = its start to Dec 31, 2nd semester = Jan 1 to its end. Administrators can edit the semester dates.
 */
class SchoolYearService
{
    /** First school year when there is none at all: the one that holds today (Jun 1 - May 31). */
    private const DEFAULT_START_MONTH = 6;

    /**
     * Creates the school years needed for today to fall inside one, and the next one after it.
     * Returns how many were created.
     */
    public function ensureCurrent(): int
    {
        $today = CarbonImmutable::today();

        return DB::transaction(function () use ($today): int {
            $created = 0;
            $latest = SchoolYear::query()->lockForUpdate()->orderByDesc('end_date')->first();

            if (! $latest) {
                $startYear = $today->month >= self::DEFAULT_START_MONTH ? $today->year : $today->year - 1;
                $latest = $this->create(CarbonImmutable::create($startYear, self::DEFAULT_START_MONTH, 1));
                $created++;
            }

            // keep adding the next school year until one reaches today
            while ($latest->end_date->lt($today)) {
                $latest = $this->create(CarbonImmutable::parse($latest->end_date)->addDay());
                $created++;
            }

            // and keep the upcoming school year ready, so its semester dates can be edited before it starts
            if ($latest->start_date->lte($today)) {
                $this->create(CarbonImmutable::parse($latest->end_date)->addDay());
                $created++;
            }

            return $created;
        });
    }

    /** A school year starting on $start, with its two semesters. */
    private function create(CarbonImmutable $start): SchoolYear
    {
        $end = $start->addYear()->subDay();
        // the 2nd semester starts on Jan 1 inside the school year
        $secondStart = CarbonImmutable::create($start->month === 1 && $start->day === 1 ? $start->year : $start->year + 1, 1, 1);

        $year = SchoolYear::create([
            'name' => $start->year.'-'.$end->year,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
        ]);

        $year->semesters()->createMany([
            ['term' => 'first', 'start_date' => $start->toDateString(), 'end_date' => $secondStart->subDay()->toDateString()],
            ['term' => 'second', 'start_date' => $secondStart->toDateString(), 'end_date' => $end->toDateString()],
        ]);

        return $year;
    }

    /** Shortest semester, in days. */
    public const MIN_SEMESTER_DAYS = 30;

    /**
     * Changes the dates of a school year's two semesters; the school year then runs from the 1st semester's start
     * to the 2nd semester's end. The rules keep school years in order, without overlaps, and keep today inside the
     * current one, so the current semester and the automatic next school year keep working.
     *
     * @return array<string, string> errors by field (first_start, first_end, second_start, second_end); empty when saved
     */
    public function updateSemesters(SchoolYear $year, string $firstStart, string $firstEnd, string $secondStart, string $secondEnd): array
    {
        $dates = array_map(fn (string $date) => CarbonImmutable::parse($date)->startOfDay(), [$firstStart, $firstEnd, $secondStart, $secondEnd]);
        $errors = $this->semesterErrors($year, ...$dates);

        if ($errors !== []) {
            return $errors;
        }

        DB::transaction(function () use ($year, $firstStart, $firstEnd, $secondStart, $secondEnd) {
            $year->semesters()->where('term', 'first')->update(['start_date' => $firstStart, 'end_date' => $firstEnd]);
            $year->semesters()->where('term', 'second')->update(['start_date' => $secondStart, 'end_date' => $secondEnd]);
            $year->update(['start_date' => $firstStart, 'end_date' => $secondEnd]);
        });

        return [];
    }

    /** @return array<string, string> */
    private function semesterErrors(SchoolYear $year, CarbonImmutable $firstStart, CarbonImmutable $firstEnd, CarbonImmutable $secondStart, CarbonImmutable $secondEnd): array
    {
        $today = CarbonImmutable::today();
        $format = fn (CarbonInterface $date) => $date->format('M d, Y');
        [$fromYear, $toYear] = array_map('intval', explode('-', $year->name));

        // an ended school year is history
        if ($year->end_date->lt($today)) {
            return ['first_start' => "SY {$year->name} has ended, so its dates can no longer be changed."];
        }

        // each semester: ends after it starts and is long enough; the 1st comes before the 2nd
        if ($firstEnd->lte($firstStart)) {
            return ['first_end' => 'The 1st semester must end after it starts.'];
        }
        if ($secondEnd->lte($secondStart)) {
            return ['second_end' => 'The 2nd semester must end after it starts.'];
        }
        if ($secondStart->lte($firstEnd)) {
            return ['second_start' => 'The 2nd semester must start after the 1st semester ends.'];
        }
        if ($firstStart->diffInDays($firstEnd) + 1 < self::MIN_SEMESTER_DAYS) {
            return ['first_end' => 'A semester must last at least '.self::MIN_SEMESTER_DAYS.' days.'];
        }
        if ($secondStart->diffInDays($secondEnd) + 1 < self::MIN_SEMESTER_DAYS) {
            return ['second_end' => 'A semester must last at least '.self::MIN_SEMESTER_DAYS.' days.'];
        }

        // the dates match the school year's name
        if ($firstStart->year !== $fromYear) {
            return ['first_start' => "The 1st semester of SY {$year->name} must start in {$fromYear}."];
        }
        if ($secondEnd->year !== $toYear) {
            return ['second_end' => "The 2nd semester of SY {$year->name} must end in {$toYear}."];
        }

        // school years stay in order and never overlap (the current semester is found by date)
        $previous = SchoolYear::query()->whereKeyNot($year->id)->whereDate('start_date', '<', $year->start_date)->orderByDesc('start_date')->first();
        if ($previous && $firstStart->lte($previous->end_date)) {
            return ['first_start' => "SY {$previous->name} ends on {$format($previous->end_date)}, so the 1st semester must start after that."];
        }
        $next = SchoolYear::query()->whereKeyNot($year->id)->whereDate('start_date', '>', $year->start_date)->orderBy('start_date')->first();
        if ($next && $secondEnd->gte($next->start_date)) {
            return ['second_end' => "SY {$next->name} starts on {$format($next->start_date)}, so the 2nd semester must end before that."];
        }

        // and it lasts at most a year
        if ($secondEnd->gt($firstStart->addYear()->subDay())) {
            return ['second_end' => 'A school year cannot last longer than a year.'];
        }

        // the school year in progress has to keep today inside it
        if ($year->start_date->lte($today)) {
            if ($firstStart->gt($today)) {
                return ['first_start' => "SY {$year->name} has already started, so the 1st semester must start on or before today."];
            }
            if ($secondEnd->lt($today)) {
                return ['second_end' => "SY {$year->name} is in progress, so the 2nd semester cannot end before today."];
            }
        }

        return [];
    }
}
