<?php

namespace App\Http\Controllers\Modules\Shared\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Shared\Report\StoreReportFilterRequest;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Http\Resources\Modules\Shared\Report\ReportExportResource;
use App\Http\Resources\Modules\Shared\Report\ReportFilterResource;
use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\ReportFilter;
use App\Models\User;
use App\Services\AttendanceAnalysisService;
use App\Services\ProgramAttendanceService;
use App\Services\SystemReportService;
use App\Support\ReportExports;
use App\Support\TermFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Generate Report (administrators, activity organizers and program heads): each user saves report filters (the type of report, its
 * period: a date range, or a school year / semester, and optionally a program) to their list, and generates any
 * saved filter's report as a PDF. An activity organizer reports on the
 * activities they organize, a program head on the activities open to the programs they head (and their students).
 */
class ReportGeneratorController extends Controller
{
    public function page(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasRole(['Administrator', 'Activity Organizer', 'Program Head']), 403);

        return Inertia::render('Shared/Reports/Generate', [
            // the user's own types (an administrator: users, logs; the others: attendance)
            'types' => collect(ReportFilter::typesFor($user))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'programs' => ProgramResource::many($this->programs($user)),
            // an administrator's reports are by role
            'roles' => $user->hasRole('Administrator') ? SystemReportService::roleOptions() : null,
            'adminTypes' => array_keys(ReportFilter::ADMIN_TYPES),
            'programRoles' => ReportFilter::PROGRAM_ROLES,
            'yearLevelRole' => ReportFilter::YEAR_LEVEL_ROLE,
            'yearLevels' => SystemReportService::yearLevelOptions(),
            'filters' => ReportFilterResource::many(
                ReportFilter::query()->whereBelongsTo($user)->with(['program', 'schoolYear', 'semester.schoolYear'])->latest()->get()
            ),
            ...TermFilter::fromRequest($request)->props(),
        ]);
    }

    /** Saves a filter to the user's list. */
    public function store(StoreReportFilterRequest $request)
    {
        $filter = $request->user()->reportFilters()->create($request->filter());

        return $this->done(back(), 'Report filter saved.', ['filter' => ReportFilterResource::one($filter->load(['program', 'schoolYear', 'semester.schoolYear']))], 201);
    }

    public function destroy(Request $request, ReportFilter $filter)
    {
        abort_unless($filter->user_id === $request->user()->id, 403);
        $filter->delete();

        return $this->done(back(), 'Report filter deleted.');
    }

    /** A saved filter's report: made in the queue (GenerateReportJob calls build); the page follows its progress (reports.exports.show). */
    public function generate(Request $request, ReportFilter $filter): JsonResponse
    {
        $user = $request->user();
        // their own filter, of a type they can still make
        abort_unless($filter->user_id === $user->id && array_key_exists($filter->type, ReportFilter::typesFor($user)), 403);
        // a program head no longer heading the program
        abort_if($filter->program_id && ! $this->programs($user)->contains('id', $filter->program_id), 403);

        $export = ReportExports::start($user, 'filter', ['filter' => $filter->id], $filter->name ?: $filter->typeLabel());

        return response()->json(['export' => ReportExportResource::one(ReportExports::get($export['id']))], 202);
    }

    /**
     * The queries of a saved filter's report (GenerateReportJob): [view, data, file name]. progress(percent): how far it is.
     *
     * @return array{0: string, 1: array, 2: string}
     */
    public function build(User $user, ReportFilter $filter, ?callable $progress = null): array
    {
        $progress ??= fn (int $percent) => null;
        $filter->load(['program', 'schoolYear', 'semester.schoolYear']);
        [$from, $to, $periodLabel] = $filter->period();
        $programId = $filter->program_id;
        $progress(20);

        // an administrator's: the system (every account, the whole log)
        if (array_key_exists($filter->type, ReportFilter::ADMIN_TYPES)) {
            $system = app(SystemReportService::class);
            $common = [
                'title' => $filter->typeLabel(),
                'period' => $periodLabel,
                'scope' => $filter->type === 'users' ? 'Every account' : 'The whole system',
                'role' => $filter->role ?? 'All roles',
                // program heads and students: their program
                'program' => $filter->program?->abbreviation,
                'yearLevel' => $filter->year_level ? (Enrollment::YEAR_LEVELS[$filter->year_level] ?? null) : null,
            ];
            [$view, $data] = $filter->type === 'users'
                ? ['reports.users', $system->users($from, $to, $filter->role, $programId, $filter->year_level)]
                : ['reports.logs', $system->logs($from, $to, $filter->role, $programId, $filter->year_level)];

            return [$view, [...$common, ...$data], ($filter->type === 'logs' ? 'activity_logs' : $filter->type).'_report'];
        }

        $common = [
            'title' => $filter->typeLabel(),
            'period' => $periodLabel,
            'scope' => $user->hasRole('Program Head') && ! $user->hasRole('Activity Organizer')
                ? 'Activities open to '.$this->programs($user)->pluck('abbreviation')->implode(', ')
                : 'Activities organized by '.$user->name,
            'program' => $filter->program?->abbreviation,
        ];
        $progress(30);

        $analyses = app(AttendanceAnalysisService::class);
        [$view, $data] = match ($filter->type) {
            'attendance' => ['reports.attendance', $this->attendanceData($user, $from, $to, $programId)],
            'activities' => ['reports.activities', $this->activitiesData($user, $from, $to, $programId)],
            'students' => ['reports.students', $this->studentsData($user, $from, $to, $programId, $analyses)],
            'analytics' => ['reports.analytics', $this->analyticsData($user, $from, $to, $programId, $analyses)],
        };

        // every report is on upright (portrait) A4 pages
        return [$view, [...$common, ...$data], $filter->type.'_report'];
    }

    /** Attendance records: each check-in in the period, at the activities in scope. */
    private function attendanceData(User $user, Carbon $from, Carbon $to, ?int $programId): array
    {
        $attendances = Attendance::query()
            ->with(['activity.activityDays', 'activity.organizer', 'user.program', Attendance::KIOSK])
            ->forActivity($this->activities($user)->pluck('id'))
            ->timedInBetween($from, $to)
            ->whereHas('user', fn ($query) => $this->students($query, $user, $programId))
            ->latestTimeIn('asc')
            // grouped by activity in the report (each in the order of its first check-in)
            ->get();
        $attended = $attendances->whereIn('status', Attendance::ATTENDED)->count();
        // who was expected but did not check in has no record: the absences and the rate are of the days held (as in the activity summary)
        $summary = $this->activitiesData($user, $from, $to, $programId);

        return [
            'attendances' => $attendances,
            'totals' => [
                'records' => $attendances->count(),
                'present' => $attended,
                'late' => $attendances->where('status', 'late')->count(),
                'absent' => $summary['rows']->sum('missed'),
                'rate' => $summary['totals']['rate'],
            ],
        ];
    }

    /** Activity summary: each activity with a day in the period: its days, expected, attended, late, missed and rate. */
    private function activitiesData(User $user, Carbon $from, Carbon $to, ?int $programId): array
    {
        $students = $this->studentList($user, $programId);
        $activities = $this->activitiesIn($user, $from, $to);
        $attendances = $this->attendancesIn($activities, $students, $from, $to)->groupBy('activity_schedule_id');

        $rows = $activities->map(function (ActivitySchedule $activity) use ($students, $attendances, $from, $to) {
            $days = $this->daysIn($activity, $from, $to);
            $dates = $days->map->dateString()->unique();
            $held = $days->filter(fn (ActivityDay $day) => $day->ends_at->lte(now()));
            // on each day held, the students it is for
            $expected = $held->sum(fn (ActivityDay $day) => $students->filter(fn (User $student) => $activity->isEligibleOn($student, $day))->count());
            $records = $attendances->get($activity->id, collect());
            $attended = $records->whereIn('status', Attendance::ATTENDED)->count();

            return [
                'activity_number' => $activity->activity_number,
                'schedule_no' => $activity->schedule_no,
                'title' => $activity->title,
                'organizer' => $activity->organizer?->name,
                'dates' => $days->first()->date->format('M d, Y').($dates->count() > 1 ? ' - '.$days->last()->date->format('M d, Y') : ''),
                'days' => $dates->count(),
                'expected' => $expected,
                'attended' => $attended,
                'late' => $records->where('status', 'late')->count(),
                'missed' => max(0, $expected - $attended),
                'rate' => $expected ? round(min(100, $attended / $expected * 100), 1).'%' : '—',
            ];
        })->values();

        $expected = $rows->sum('expected');
        $attended = $rows->sum('attended');

        return [
            'rows' => $rows,
            'totals' => [
                'activities' => ActivitySchedule::countActivities($activities),
                'schedules' => $rows->count(),
                'expected' => $expected,
                'attended' => $attended,
                'rate' => $expected ? round(min(100, $attended / $expected * 100), 1).'%' : '—',
            ],
        ];
    }

    /** Student summary: each student, their activity days in the period, attended, late, missed, rate and rolling average. */
    private function studentsData(User $user, Carbon $from, Carbon $to, ?int $programId, AttendanceAnalysisService $analyses): array
    {
        $students = $this->studentList($user, $programId);
        $activities = $this->activitiesIn($user, $from, $to);
        $attendances = $this->attendancesIn($activities, $students, $from, $to)->groupBy('user_id');
        $held = $activities->mapWithKeys(fn (ActivitySchedule $activity) => [
            $activity->id => $this->daysIn($activity, $from, $to)->filter(fn (ActivityDay $day) => $day->ends_at->lte(now())),
        ]);
        $analysis = $analyses->analyzeMany($students->load('attendances'))->keyBy(fn (array $item) => $item['user']->id);

        $rows = $students->map(function (User $student) use ($activities, $held, $attendances, $analysis) {
            $expected = $activities->sum(fn (ActivitySchedule $activity) => $held[$activity->id]->filter(fn (ActivityDay $day) => $activity->isEligibleOn($student, $day))->count());
            $records = $attendances->get($student->id, collect());
            $attended = $records->whereIn('status', Attendance::ATTENDED)->count();
            $rolling = $analysis->get($student->id);

            return [
                'id_number' => $student->id_number,
                'name' => $student->name,
                'program' => $student->program?->abbreviation,
                'year_level' => Enrollment::levelLabel($student->currentEnrollment),
                'expected' => $expected,
                'attended' => $attended,
                'late' => $records->where('status', 'late')->count(),
                'missed' => max(0, $expected - $attended),
                'rate' => $expected ? round(min(100, $attended / $expected * 100), 1).'%' : '—',
                'rolling' => $rolling && $rolling['rolling_attendance'] !== null ? round($rolling['rolling_attendance'], 1).'%' : '—',
                'below' => (bool) ($rolling['below_threshold'] ?? false),
            ];
        })
            // the students who had an activity day in the period
            ->filter(fn (array $row) => $row['expected'] > 0 || $row['attended'] > 0)
            ->sortBy('name')
            ->values();

        return [
            'rows' => $rows,
            'totals' => [
                'students' => $rows->count(),
                'below' => $rows->where('below', true)->count(),
                'attended' => $rows->sum('attended'),
                'missed' => $rows->sum('missed'),
            ],
        ];
    }

    /**
     * Attendance analytics: the rolling average analysis of each student over the activity days in the period (the
     * activities in scope): those below the 75% threshold, those whose participation is declining, and every student
     * analysed.
     */
    private function analyticsData(User $user, Carbon $from, Carbon $to, ?int $programId, AttendanceAnalysisService $analyses): array
    {
        $students = $this->studentList($user, $programId)->load('attendances');
        $activities = $this->activitiesIn($user, $from, $to);
        $percent = fn (?float $value) => $value === null ? '—' : round($value, 1).'%';

        $rows = $analyses->analyzeWithin($students, $activities, $from, $to)
            ->filter(fn (array $analysis) => $analysis['activities_analyzed'] > 0)
            ->map(fn (array $analysis) => [
                'id_number' => $analysis['user']->id_number,
                'name' => $analysis['user']->name,
                'program' => $analysis['user']->program?->abbreviation,
                'year_level' => Enrollment::levelLabel($analysis['user']->currentEnrollment),
                'analyzed' => $analysis['activities_analyzed'],
                'attended' => collect($analysis['window'])->where('score', '>', 0)->count(),
                'rolling_value' => $analysis['rolling_attendance'],
                'rolling' => $percent($analysis['rolling_attendance']),
                'trend' => ucfirst($analysis['trend'] ?? 'stable'),
                'declining' => $analysis['trend'] === 'declining',
                'absences' => $analysis['consecutive_absences'],
                'confidence' => ucfirst($analysis['confidence']),
                'below' => (bool) $analysis['below_threshold'],
                'reason' => $analysis['flag_reason'],
            ])
            ->sortBy('name')
            ->values();

        $average = $rows->whereNotNull('rolling_value')->avg('rolling_value');
        // each year level's and each program's rolling average, as a group (as on the Analytics page; newest activities first)
        // (those with no activity analysed in the period are left out)
        $groupRows = fn (Collection $groups) => $groups->filter(fn (array $group) => $group['activities_analyzed'] > 0)->values()->map(fn (array $group) => [
            'label' => $group['label'],
            'students' => $group['students'],
            'analyzed' => $group['activities_analyzed'],
            'rolling' => $percent($group['rolling_attendance']),
            // the bar's length (0-100)
            'bar' => min(100, max(0, (float) $group['rolling_attendance'])),
            'trend' => ucfirst($group['trend'] ?? 'stable'),
            'below' => (bool) $group['below_threshold'],
        ]);
        $groups = app(ProgramAttendanceService::class);
        $newest = $activities->reverse()->values();

        return [
            'rows' => $rows,
            'byYearLevel' => $groupRows($groups->yearLevelRollingAverages($students, $newest)),
            // (a report of one program: its own row only, so none)
            'byProgram' => $programId ? collect() : $groupRows($groups->programRollingAverages($students, $newest)),
            // each program's year levels, or its sections ("1-A") when it is divided into sections (a report of one
            // program: the same as By Year Level, so none, unless it has sections)
            'byProgramYear' => $byProgramYear = $students->filter(fn (User $student) => ! $programId || $student->program?->has_sections)
                ->groupBy(fn (User $student) => $student->program?->abbreviation ?? 'No program')->sortKeys()
                ->map(fn (Collection $program) => $groupRows($program->first()->program?->has_sections
                    ? $groups->sectionRollingAverages($program, $newest, false)
                    : $groups->yearLevelRollingAverages($program, $newest)))->filter->isNotEmpty(),
            // the programs of By Program and Year Level shown by section
            'sectioned' => $byProgramYear->keys()->filter(fn (string $abbreviation) => $students->first(fn (User $student) => $student->program?->abbreviation === $abbreviation)?->program?->has_sections)->values()->all(),
            'below' => $rows->where('below', true)->sortBy('rolling_value')->values(),
            'declining' => $rows->where('declining', true)->where('below', false)->values(),
            'window' => max(1, (int) config('attendance_analysis.rolling_window', 5)),
            'threshold' => (float) config('attendance_analysis.alert_threshold', 75),
            'totals' => [
                'students' => $rows->count(),
                'below' => $rows->where('below', true)->count(),
                'declining' => $rows->where('declining', true)->count(),
                'average' => $percent($average),
            ],
        ];
    }

    /** The activities in the user's scope (an organizer's own; a program head's programs'). */
    private function activities(User $user): Builder
    {
        return ActivitySchedule::query()->when(
            $user->hasRole('Activity Organizer'),
            fn ($query) => $query->organizedBy($user->id),
            fn ($query) => $query->forPrograms($user->headedProgramIds()),
        );
    }

    /** Those with a day in the period (cancelled days left out), with their days and organizer. */
    private function activitiesIn(User $user, Carbon $from, Carbon $to): Collection
    {
        return $this->activities($user)
            ->whereHas('activityDays', fn ($days) => $days->where('status', '!=', 'cancelled')->whereBetween('date', [$from->toDateString(), $to->toDateString()]))
            ->with(['activityDays', 'organizer', 'programs'])
            ->orderByStart()
            ->get()
            ->filter(fn (ActivitySchedule $activity) => $this->daysIn($activity, $from, $to)->isNotEmpty())
            ->values();
    }

    /** An activity's days in the period that take place (ActivitySchedule::takesPlace). */
    private function daysIn(ActivitySchedule $activity, Carbon $from, Carbon $to): Collection
    {
        return $activity->days()->filter(fn (ActivityDay $day) => $activity->takesPlace($day)
            && $day->dateString() >= $from->toDateString() && $day->dateString() <= $to->toDateString())->values();
    }

    /** The check-ins of these students on the activities' days in the period that have ended and are for them (what the expected counts). */
    private function attendancesIn(Collection $activities, Collection $students, Carbon $from, Carbon $to): Collection
    {
        $byId = $activities->keyBy('id');
        $students = $students->keyBy('id');
        $held = $byId->map(fn (ActivitySchedule $activity) => $this->daysIn($activity, $from, $to)
            ->filter(fn (ActivityDay $day) => $day->ends_at->lte(now()))
            ->keyBy(fn (ActivityDay $day) => $day->slot()));

        return Attendance::query()
            ->forActivity($activities->pluck('id'))
            ->whereIn('user_id', $students->pluck('id'))
            ->get()
            ->filter(function (Attendance $record) use ($byId, $held, $students) {
                $day = $held[$record->activity_schedule_id]->get($record->slot());

                return $day && $byId[$record->activity_schedule_id]->isEligibleOn($students[$record->user_id], $day);
            })
            ->values();
    }

    /** The students in scope (a program head: their programs'), narrowed to a program. */
    private function students(Builder $query, User $user, ?int $programId): Builder
    {
        return $query->withRole('Student')
            ->when(! $user->hasRole('Activity Organizer'), fn ($students) => $students->inPrograms($user->headedProgramIds()))
            ->when($programId, fn ($students) => $students->inProgram($programId));
    }

    private function studentList(User $user, ?int $programId): Collection
    {
        return $this->students(User::query(), $user, $programId)->with(['program', 'latestEnrollment', 'currentEnrollment.section', 'enrollments', 'roles'])->get();
    }

    /** The programs the user can report on (a program head: theirs). */
    private function programs(User $user): Collection
    {
        return Program::query()
            // a program head: theirs (administrators and activity organizers: every program)
            ->when(! $user->hasRole(['Activity Organizer', 'Administrator']), fn ($query) => $query->whereIn('id', $user->headedProgramIds()))
            ->orderBy('abbreviation')
            ->get();
    }
}
