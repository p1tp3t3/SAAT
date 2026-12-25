<?php

namespace App\Services;

use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\ProgramSection;
use App\Models\User;
use App\Services\RollingAverage\Stages\DetectTrend;
use App\Support\Present;
use App\Support\TermFilter;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Attendance of a group of students at a group of activities: the students of a Program Head's programs,
 * or the students an Activity Organizer's activities are open to.
 * Each day (time slot) of an activity counts once it has ended; every student it is for is expected at it.
 */
class ProgramAttendanceService
{
    public function __construct(private AttendanceAnalysisService $analyses) {}

    /**
     * The students in a year level (1-4), or all of them (null): their year level in the semester picked with the
     * School Year / Semester dropdowns, else in the current semester.
     */
    public function inYearLevel(Collection $students, ?int $yearLevel, ?TermFilter $term = null): Collection
    {
        if ($yearLevel === null) {
            return $students;
        }

        return $students->filter(fn (User $student) => ($term ? $term->yearLevelOf($student) : (int) $student->currentEnrollment?->year_level) === $yearLevel)->values();
    }

    /** The students in a section (its id), or all of them (null): their section in the semester picked, else the current one. */
    public function inSection(Collection $students, ?int $sectionId, ?TermFilter $term = null): Collection
    {
        if ($sectionId === null) {
            return $students;
        }

        return $students->filter(fn (User $student) => ($term ? $term->sectionOf($student) : $student->currentEnrollment?->program_section_id) === $sectionId)->values();
    }

    /**
     * The section filter of a list page: the sections of the program shown (when divided into sections; of the year
     * level picked), and ?section=<id> when it is one of them.
     *
     * @return array{options: array<int, array{id: int, label: string}>, selected: ?int}
     */
    public static function sectionFilter(Request $request, ?int $programId, ?int $yearLevel): array
    {
        $program = $programId ? Program::find($programId) : null;
        if (! $program?->has_sections) {
            return ['options' => [], 'selected' => null];
        }
        $sections = $program->sections()->when($yearLevel, fn ($query) => $query->where('year_level', $yearLevel))->get();
        $picked = $request->integer('section');

        return [
            // "Section A" within a year level, else "Section 1-A"
            'options' => $sections->map(fn (ProgramSection $section) => [
                'id' => $section->id,
                'label' => 'Section '.($yearLevel ? $section->name : $section->code()).($section->archived_at ? ' (archived)' : ''),
            ])->values()->all(),
            'selected' => $sections->contains('id', $picked) ? $picked : null,
        ];
    }

    /** ?year_level=1-4 of a list page, or null (every year level). */
    public static function pickedYearLevel(Request $request): ?int
    {
        $level = $request->integer('year_level');

        return array_key_exists($level, Enrollment::YEAR_LEVELS) ? $level : null;
    }

    /**
     * The programs' students (every student when null), with their attendance records.
     *
     * @param  array<int, int>|null  $programIds
     */
    public function students(?array $programIds): Collection
    {
        return User::query()
            ->withRole('Student')
            ->when($programIds !== null, fn ($query) => $query->inPrograms($programIds))
            ->with(['roles', 'latestEnrollment', 'program', 'currentEnrollment.section', 'enrollments', 'attendances.activity.activityDays'])
            ->orderByName()
            ->get();
    }

    /**
     * Activities open to any of the programs, newest first (without those cancelled, or archived before they were held).
     *
     * @param  array<int, int>  $programIds
     */
    public function activities(array $programIds): Collection
    {
        return ActivitySchedule::query()
            ->forPrograms($programIds)
            ->status(['pending', 'active', 'completed'])
            ->with(['organizer', 'activityDays'])
            ->orderByStart('desc')
            ->get()
            ->filter(fn (ActivitySchedule $activity) => $this->isHeld($activity))
            ->values();
    }

    /** At least one of its days takes place (ActivitySchedule::takesPlace). */
    public function isHeld(ActivitySchedule $activity): bool
    {
        return $activity->days()->contains(fn (ActivityDay $day) => $activity->takesPlace($day));
    }

    /** Every day of it that takes place has ended. */
    public function hasEnded(ActivitySchedule $activity): bool
    {
        $days = $activity->days()->filter(fn (ActivityDay $day) => $activity->takesPlace($day));

        return $days->isNotEmpty() && $days->every(fn (ActivityDay $day) => $day->ends_at->lte(now()));
    }

    /** Days of the activity that have ended: each one expects its students (attendance is per day). */
    public function endedDays(ActivitySchedule $activity): int
    {
        return $activity->endedDays()->count();
    }

    /** Records for these days of the activity (the ended ones by default), at most one per day. */
    private function heldRecords(ActivitySchedule $activity, Collection $records, ?Collection $days = null): Collection
    {
        $slots = ($days ?? $activity->endedDays())->map->slot()->all();

        return $records->filter(fn (Attendance $record) => in_array($record->slot(), $slots, true));
    }

    /**
     * Expected / attended per activity, counting only the given students, on the days that have ended. Before any has (or
     * with $live: an activity being monitored), on the days whose Time In has opened, so the check-ins so far show.
     * ended: all of it has; held: at least one day has, so it has a rate.
     *
     * @return Collection<int, array{activity: ActivitySchedule, expected: int, present: int, absent: ?int, attendance_rate: ?float}>
     */
    public function activityStats(Collection $activities, Collection $students, bool $live = false): Collection
    {
        $records = $students->flatMap(fn (User $student) => $student->attendances)->groupBy('activity_schedule_id');
        $byId = $students->keyBy('id');

        return $activities->map(function (ActivitySchedule $activity) use ($records, $students, $byId, $live) {
            $held = $this->endedDays($activity) > 0;
            $days = $held && ! $live
                ? $activity->endedDays()
                : $activity->days()->filter(fn (ActivityDay $day) => $activity->takesPlace($day) && $day->opensAt()->lte(now()))->values();
            // each student on each of those days that is for them (before any has opened: the students it is open to)
            $expected = $days->isNotEmpty()
                ? $days->sum(fn (ActivityDay $day) => $students->filter(fn (User $student) => $activity->isEligibleOn($student, $day))->count())
                : $students->filter(fn (User $student) => $activity->isEligibleFor($student))->count();
            $attended = $this->heldRecords($activity, $records->get($activity->id, collect())->whereIn('status', Attendance::ATTENDED), $days)
                ->filter(fn (Attendance $record) => $activity->expects($byId[$record->user_id], $record->slot()));
            $present = $attended->count();
            $ended = $this->hasEnded($activity);

            return [
                'activity' => $activity,
                'ended' => $ended,
                'held' => $held,
                'expected' => $expected,
                'present' => $present,
                // nobody is absent from a day that is still running or upcoming
                'absent' => $held ? max(0, $expected - $present) : null,
                'attendance_rate' => $held && $expected ? round($present / $expected * 100, 2) : null,
            ];
        });
    }

    /**
     * Each student's eligible (ended) activity days, attended, missed and rate.
     */
    public function studentStats(Collection $students, Collection $activities): Collection
    {
        $ended = $activities->filter(fn (ActivitySchedule $activity) => $this->endedDays($activity) > 0);

        return $students->map(function (User $student) use ($ended) {
            $eligibleActivities = $ended->filter(fn (ActivitySchedule $activity) => $activity->isEligibleFor($student));
            // one expected attendance per day of each activity (the days that are for them)
            $eligible = $eligibleActivities->sum(fn (ActivitySchedule $activity) => $activity->endedDaysFor($student)->count());
            $attended = $eligibleActivities->flatMap(fn (ActivitySchedule $activity) => $this->heldRecords(
                $activity,
                $student->attendances->where('activity_schedule_id', $activity->id)->whereIn('status', Attendance::ATTENDED)
            )->filter(fn (Attendance $record) => $activity->expects($student, $record->slot())));
            $count = $attended->unique(fn (Attendance $record) => $record->activity_schedule_id.'|'.$record->slot())->count();
            $lastSeen = $student->attendances->sortByDesc('check_in_time')->first();

            return [
                'user' => $student,
                'eligible' => $eligible,
                'attended' => $count,
                'missed' => max(0, $eligible - $count),
                'attendance_rate' => $eligible ? round($count / $eligible * 100, 2) : null,
                'last_attended' => $lastSeen?->check_in_time,
            ];
        });
    }

    /** Totals for the dashboard tiles. */
    public function summary(Collection $activityStats, Collection $students): array
    {
        $ended = $activityStats->where('ended', true);
        // the days held, also of activities with days to go
        $held = $activityStats->where('held', true);
        $expected = $held->sum('expected');
        $attended = $held->sum('present');
        $absent = max(0, $expected - $attended);

        return [
            'students' => $students->count(),
            // activities; completed and upcoming count their schedules
            'activities' => ActivitySchedule::countActivities($activityStats->pluck('activity')),
            'schedules' => $activityStats->count(),
            'completed' => $ended->count(),
            'upcoming' => $activityStats->where('ended', false)->count(),
            'attended' => $attended,
            'absent' => $absent,
            'attendance_rate' => $expected ? round($attended / $expected * 100, 2) : null,
            'absence_rate' => $expected ? round($absent / $expected * 100, 2) : null,
        ];
    }

    /**
     * Everything an analytics page shows (Program Head and Activity Organizer): the totals, attendance per activity
     * over time, by year level and by program, each student's rolling average analysis
     * and the students with the lowest attendance.
     */
    public function analytics(Collection $students, Collection $activities): array
    {
        $activityStats = $this->activityStats($activities, $students);
        $studentStats = $this->studentStats($students, $activities);

        // totals of a group of students: attended / eligible
        $rates = function (Collection $group): array {
            $eligible = $group->sum('eligible');
            $attended = $group->sum('attended');

            return [
                'students' => $group->count(),
                'eligible' => $eligible,
                'attended' => $attended,
                'attendance_rate' => $eligible ? round($attended / $eligible * 100, 2) : null,
            ];
        };

        return [
            'summary' => $this->summary($activityStats, $students),
            // oldest first, only activities that have taken place (a day of them at least)
            'trend' => $activityStats->where('held', true)->reverse()->map(fn (array $item) => [
                'id' => $item['activity']->id,
                'title' => $item['activity']->title,
                'date' => Present::date($item['activity']->start_date, 'M d'),
                'expected' => $item['expected'],
                'attended' => $item['present'],
                'attendance_rate' => $item['attendance_rate'],
            ])->filter(fn (array $item) => $item['attendance_rate'] !== null)->values(),
            'byYearLevel' => collect(Enrollment::YEAR_LEVELS)->map(fn (string $label, int $level) => [
                'label' => $label,
                ...$rates($studentStats->filter(fn (array $item) => $item['user']->currentEnrollment?->year_level === $level)),
            ])->values(),
            'byProgram' => $studentStats->groupBy(fn (array $item) => $item['user']->program?->abbreviation ?? 'No program')
                ->map(fn (Collection $group, string $program) => ['label' => $program, ...$rates($group)])
                ->sortBy('label')
                ->values(),
            // the rolling average of each program and of each year level, as a group
            'programRolling' => $this->programRollingAverages($students, $activities),
            'yearLevelRolling' => $this->yearLevelRollingAverages($students, $activities),
            // each program's year levels: their rolling average and overall rate, one entry per program
            'programYearRolling' => $students->groupBy(fn (User $student) => $student->program?->abbreviation ?? 'No program')->sortKeys()
                ->map(fn (Collection $group, string $program) => [
                    'program' => $program,
                    'groups' => $this->yearLevelRollingAverages($group, $activities)->map(fn (array $row) => [
                        ...$row,
                        'attendance_rate' => $rates($studentStats->filter(fn (array $item) => ($item['user']->program?->abbreviation ?? 'No program') === $program
                            && Enrollment::yearLevelLabel($item['user']->currentEnrollment?->year_level) === $row['label']))['attendance_rate'],
                    ])->values(),
                ])->values(),
            // each sectioned program's sections ("1-A"): their rolling average and overall rate, one entry per program
            'programSectionRolling' => $students->filter(fn (User $student) => $student->currentEnrollment?->section)
                ->groupBy(fn (User $student) => $student->program?->abbreviation ?? 'No program')->sortKeys()
                ->map(fn (Collection $group, string $program) => [
                    'program' => $program,
                    'groups' => $this->sectionRollingAverages($group, $activities, false)->map(fn (array $row) => [
                        ...$row,
                        'attendance_rate' => $rates($studentStats->filter(fn (array $item) => ($item['user']->program?->abbreviation ?? 'No program') === $program
                            && $item['user']->currentEnrollment?->section?->code() === $row['label']))['attendance_rate'],
                    ])->values(),
                ])->values(),
            'needsAttention' => $studentStats
                ->filter(fn (array $item) => $item['attendance_rate'] !== null)
                ->sortBy('attendance_rate')
                ->take(10)
                ->map(fn (array $item) => [
                    'id' => $item['user']->id,
                    'name' => $item['user']->name,
                    'id_number' => $item['user']->id_number,
                    'program' => $item['user']->program?->abbreviation,
                    'year_level' => Enrollment::levelLabel($item['user']->currentEnrollment),
                    'attendance_rate' => $item['attendance_rate'],
                    'missed' => $item['missed'],
                ])->values(),
            // each student's analysis (RollingAverageResource): the page works out the average and who is below the threshold
            'analyses' => $this->analyses($students),
        ];
    }

    /**
     * Each student's attendance at the given activities (studentStats) with their analysis under 'analysis'
     * (a students list: StudentAttendanceResource).
     */
    public function studentStatsWithAnalysis(Collection $students, Collection $activities): Collection
    {
        $analyses = $this->analyses($students)->keyBy(fn (array $analysis) => $analysis['user']->id);

        return $this->studentStats($students, $activities)
            ->map(fn (array $item) => [...$item, 'analysis' => $analyses[$item['user']->id]])
            ->values();
    }

    /** The rolling average of each program (groupRollingAverages), by abbreviation. */
    public function programRollingAverages(Collection $students, Collection $activities): Collection
    {
        return $this->groupRollingAverages($students->groupBy(fn (User $student) => $student->program?->abbreviation ?? 'No program')->sortKeys(), $activities);
    }

    /** The rolling average of each year level (groupRollingAverages): the students' current year level, 1st to 4th. */
    public function yearLevelRollingAverages(Collection $students, Collection $activities): Collection
    {
        $groups = collect(Enrollment::YEAR_LEVELS)
            ->mapWithKeys(fn (string $label, int $level) => [$label => $students->filter(fn (User $student) => $student->currentEnrollment?->year_level === $level)->values()])
            ->filter(fn (Collection $group) => $group->isNotEmpty());

        return $this->groupRollingAverages($groups, $activities);
    }

    /**
     * The rolling average of each section (groupRollingAverages): the students' current one, "BSN 1-A"
     * ($withProgram false: "1-A", for one program's students). Students not in a section are left out.
     */
    public function sectionRollingAverages(Collection $students, Collection $activities, bool $withProgram = true): Collection
    {
        $groups = $students->filter(fn (User $student) => $student->currentEnrollment?->section)
            ->sortBy(fn (User $student) => sprintf('%s %d %s', $student->program?->abbreviation, $student->currentEnrollment->section->year_level, $student->currentEnrollment->section->name))
            ->groupBy(fn (User $student) => $withProgram
                ? Enrollment::sectionGroup($student->currentEnrollment, $student->program?->abbreviation)
                : $student->currentEnrollment->section->code())
            ->map->values();

        return $this->groupRollingAverages($groups, $activities);
    }

    /**
     * The rolling average of each group of students (label => students): the group's attendance rate at each of its
     * last `window` activities that have taken place (an activity counts for a group when some of its students were
     * expected; all of its schedules together, as one: attended / expected over all their days), averaged:
     * (x1 + x2 + ... + xn) / n. The trend and the alert follow the same rules as a student's (config/attendance_analysis.php).
     */
    private function groupRollingAverages(Collection $groups, Collection $activities): Collection
    {
        $window = max(1, (int) config('attendance_analysis.rolling_window', 5));
        $threshold = (float) config('attendance_analysis.alert_threshold', 75);
        $minimum = (int) config('attendance_analysis.alert_min_activities', 3);

        return $groups
            ->map(function (Collection $group, string $label) use ($activities, $window, $threshold, $minimum) {
                // schedules come newest first: one rate per activity (its schedules together), the latest `window`, then
                // oldest first for the trend
                $rates = $this->activityStats($activities, $group)
                    ->filter(fn (array $item) => $item['attendance_rate'] !== null)
                    ->groupBy(fn (array $item) => $item['activity']->activity_id ?: 'schedule-'.$item['activity']->id)
                    ->map(fn (Collection $items) => round($items->sum('present') / $items->sum('expected') * 100, 2))
                    ->take($window)
                    ->reverse()
                    ->values();
                $average = $rates->isNotEmpty() ? round($rates->avg(), 2) : null;

                return [
                    'label' => $label,
                    'students' => $group->count(),
                    'activities_analyzed' => $rates->count(),
                    'rolling_window' => $window,
                    'rolling_attendance' => $average,
                    'trend' => DetectTrend::of($rates->map(fn (float $rate) => $rate / 100)),
                    'threshold' => $threshold,
                    'below_threshold' => $rates->count() >= $minimum && $average !== null && $average < $threshold,
                ];
            })
            ->values();
    }

    /** The rolling average analysis of each student (the same as the dashboards). */
    public function analyses(Collection $students): Collection
    {
        return $this->analyses->analyzeMany($students);
    }

    /**
     * One activity's roster: every given student it is open to, with their attendance.
     * Of several days: their latest day that has opened (else their first), and how many of their days so far they attended.
     * Status: present, late, absent (Time In closed without them) or waiting (it has not closed yet).
     */
    public function roster(ActivitySchedule $activity, Collection $students): Collection
    {
        // the kiosk of each Time In and Time Out
        EloquentCollection::make($students->flatMap->attendances->where('activity_schedule_id', $activity->id))->loadMissing(Attendance::KIOSK);

        return $students
            ->filter(fn (User $student) => $activity->isEligibleFor($student))
            ->map(function (User $student) use ($activity) {
                $days = $activity->days()->filter(fn (ActivityDay $day) => $activity->takesPlace($day) && $activity->isEligibleOn($student, $day))->values();
                $opened = $days->filter(fn (ActivityDay $day) => $day->opensAt()->lte(now()))->values();
                $day = $opened->last() ?? $days->first();
                $records = $student->attendances->where('activity_schedule_id', $activity->id);
                /** @var Attendance|null $record */
                $record = $day ? $records->first(fn (Attendance $item) => $item->slot() === $day->slot()) : null;
                $status = $record && $record->attended()
                    ? $record->status
                    : ($day && $day->timeInClosesAt()->lt(now()) ? 'absent' : 'waiting');

                return [
                    'user' => $student,
                    'record' => $record,
                    'status' => $status,
                    'day' => $day ? $activity->dayLabel($day) : null,
                    'days_attended' => $this->heldRecords($activity, $records->whereIn('status', Attendance::ATTENDED), $opened)->count(),
                    'days_opened' => $opened->count(),
                ];
            })
            ->values();
    }
}
