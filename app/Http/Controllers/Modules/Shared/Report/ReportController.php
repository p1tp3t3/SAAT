<?php

namespace App\Http\Controllers\Modules\Shared\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Shared\Report\ActivityReportRequest;
use App\Http\Requests\Modules\Shared\Report\AttendanceReportRequest;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Http\Resources\Modules\Shared\Report\ActivityReportResource;
use App\Http\Resources\Modules\Shared\Report\AttendanceReportResource;
use App\Http\Resources\Modules\Shared\Report\RecentActivityResource;
use App\Http\Resources\Modules\Shared\RollingAverageResource;
use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Program;
use App\Models\User;
use App\Services\AttendanceAnalysisService;
use App\Services\AttendanceAnalyticsService;
use App\Support\Present;
use App\Support\ReportScope;
use App\Support\TermFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    /**
     * What the user's reports cover (App\Support\ReportScope): administrators everything, activity organizers their
     * activities, program heads the activities for their programs and their programs' students.
     */
    protected function scope(Request $request): ReportScope
    {
        return ReportScope::for($request->user());
    }

    /** The programs to pick from: a program head's own, everyone else's all. */
    protected function programs(ReportScope $scope)
    {
        return Program::query()->when($scope->programIds !== null, fn ($query) => $query->whereKey($scope->programIds))->orderBy('abbreviation')->get();
    }

    /** The program picked, when it is one the user can pick (null: none). */
    protected function pickedProgram(ReportScope $scope, mixed $programId): ?int
    {
        $programId = (int) $programId ?: null;

        return $programId && ($scope->programIds === null ? Program::whereKey($programId)->exists() : in_array($programId, $scope->programIds, true)) ? $programId : null;
    }

    /**
     * Attendance records matching the validated filters (AttendanceReportRequest) and the period (App\Support\TermFilter:
     * a school year / semester, or a date range), within the user's activities.
     */
    protected function filteredAttendances(AttendanceReportRequest $request, bool $studentsOnly = true): Builder
    {
        $scope = $this->scope($request);
        $filters = $request->filters();

        return Attendance::query()
            ->with('activity', 'user.program', Attendance::KIOSK)
            ->when($studentsOnly, fn ($query) => $query->whereHas('user', fn ($user) => $user->withRole('Student')))
            ->when(! $scope->all(), fn ($query) => $query->whereHas('activity', fn ($activity) => $scope->activities($activity)))
            // a program head's: their programs' students only
            ->when($scope->programIds !== null, fn ($query) => $query->whereHas('user', fn ($user) => $scope->students($user)))
            ->when($filters['activity_id'] ?? null, fn ($query, $id) => $query->forActivity((int) $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($this->pickedProgram($scope, $filters['program_id'] ?? null), fn ($query, $id) => $query->whereHas('user', fn ($user) => $user->inProgram($id)))
            // the period: check-ins in it
            ->tap(fn ($query) => TermFilter::fromRequest($request)->attendances($query));
    }

    public function attendance(AttendanceReportRequest $request, AttendanceAnalyticsService $analytics): Response
    {
        $reportScope = $this->scope($request);
        $term = TermFilter::fromRequest($request);
        $filters = $request->filters();
        // what the cards count
        $scope = [$reportScope, $term->from()?->toDateString(), $term->to()?->toDateString(), $filters['activity_id'] ?? null, $this->pickedProgram($reportScope, $filters['program_id'] ?? null)];

        return Inertia::render('Shared/Reports/Attendance', [
            // counted: in the cards' totals (a check-in of a day that has not ended is not yet)
            'attendances' => function () use ($request, $analytics, $scope) {
                $counted = array_flip($analytics->countedIds(...$scope));

                return array_map(fn (array $row) => [...$row, 'counted' => isset($counted[$row['id']])], AttendanceReportResource::many($this->filteredAttendances($request)->get()));
            },
            // the lists of the Absent and Rate cards: sent when one is clicked
            'absences' => Inertia::optional(fn () => $analytics->absences(...$scope)->map(fn (array $item) => [
                'id' => $item['activity']->id.'|'.$item['day']->slot().'|'.$item['user']->id,
                'activity' => $item['activity']->title,
                'activity_number' => $item['activity']->fullNumber(),
                'student' => $item['user']->name,
                'id_number' => $item['user']->id_number,
                'program' => $item['user']->program?->abbreviation ?? '—',
                'date' => $item['day']->date->format('M d, Y'),
                'date_iso' => $item['day']->starts_at->toIso8601String(),
                'day' => $item['activity']->dayCount() > 1 ? $item['activity']->dayName($item['day']) : null,
                'time' => Present::date($item['day']->starts_at, 'g:i A').' – '.Present::date($item['day']->ends_at, 'g:i A'),
            ])),
            'rates' => Inertia::optional(fn () => $analytics->rates(...$scope)->map(fn (array $row) => [
                ...$row,
                'id' => $row['activity']->getRouteKey(),
                'activity' => $row['activity']->title,
                'activity_number' => $row['activity']->fullNumber(),
            ])),
            'activities' => ActivitySchedule::query()
                ->tap(fn ($query) => $reportScope->activities($query))
                ->get()
                ->sortBy([['title', 'asc'], ['sequence', 'asc']])->values()
                // (schedules of the same activity: with their number)
                ->pipe(fn ($list) => $list->map(fn (ActivitySchedule $activity) => [
                    'id' => $activity->id,
                    'title' => $activity->title.($list->where('activity_id', $activity->activity_id)->count() > 1 ? " - {$activity->schedule_title} ({$activity->schedule_no})" : ''),
                ])->values()),
            'programs' => ProgramResource::many($this->programs($reportScope)),
            'summary' => fn () => $analytics->globalSummary(...$scope),
            'filters' => $filters,
            'isAdmin' => $reportScope->all(),
            ...$term->props(),
        ]);
    }

    public function activities(ActivityReportRequest $request, AttendanceAnalyticsService $analytics): Response
    {
        $scope = $this->scope($request);
        $filters = $request->validated();
        $programId = $this->pickedProgram($scope, $filters['program_id'] ?? null);
        $term = TermFilter::fromRequest($request);
        ActivityDay::updateStatuses();

        $activities = ActivitySchedule::with('organizer')
            ->tap(fn ($query) => $scope->activities($query))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->status($status))
            ->when($scope->all() ? ($filters['organizer_id'] ?? null) : null, fn ($query, $id) => $query->organizedBy($id))
            // open to the program picked
            ->when($programId, fn ($query, $id) => $query->forPrograms([$id]))
            ->tap(fn ($query) => $term->activities($query))
            ->get();

        // the period's days and the program's students only, when picked
        $performance = $analytics->activityPerformance($scope, $term->from()?->toDateString(), $term->to()?->toDateString(), $programId)
            ->keyBy(fn ($item) => $item['activity']->id);

        return Inertia::render('Shared/Reports/Activities', [
            'activities' => $activities->map(fn (ActivitySchedule $activity) => ActivityReportResource::one($activity, $performance->get($activity->id)))->values(),
            'programs' => ProgramResource::many($this->programs($scope)),
            'filters' => array_filter(['program_id' => $programId, 'status' => $filters['status'] ?? null]),
            'isAdmin' => $scope->all(),
            ...$term->props(),
        ]);
    }

    /**
     * The overview: totals, the rolling average analysis, recent and top activities, in the period (a school year /
     * semester, or a date range) and for a program, when picked.
     */
    public function summary(Request $request, AttendanceAnalysisService $analysisService, AttendanceAnalyticsService $analytics): Response
    {
        $scope = $this->scope($request);
        $term = TermFilter::fromRequest($request);
        ActivityDay::updateStatuses();
        $programId = $this->pickedProgram($scope, $request->integer('program_id'));

        $activityQuery = ActivitySchedule::query()
            ->tap(fn ($query) => $scope->activities($query))
            ->when($programId, fn ($query, $id) => $query->forPrograms([$id]))
            ->tap(fn ($query) => $term->activities($query));

        $studentAttendances = Attendance::query()
            ->whereHas('user', fn ($user) => $scope->students($user->withRole('Student'))->when($programId, fn ($users, $id) => $users->inProgram($id)))
            ->forActivity((clone $activityQuery)->select('activity_schedules.id'))
            ->tap(fn ($query) => $term->attendances($query));

        $analyses = $analysisService->dashboardAnalyses($scope)
            ->when($programId, fn ($items, $id) => $items->filter(fn (array $item) => (int) $item['user']->program_id === $id)->values());
        // a period: the rolling average over its activity days only
        if ($term->active()) {
            $students = $analyses->pluck('user');
            $analyses = $analysisService
                ->analyzeWithin($students, (clone $activityQuery)->with('activityDays')->get(), $term->from() ?? Carbon::create(2000), $term->to() ?? now()->endOfDay())
                ->filter(fn (array $analysis) => $analysis['activities_analyzed'] > 0)
                ->values();
        }

        return Inertia::render('Shared/Reports/Summary', [
            'totals' => [
                'activities' => (clone $activityQuery)->distinct()->count('activity_schedules.activity_id'),
                'schedules' => (clone $activityQuery)->count(),
                'active' => (clone $activityQuery)->status('active')->count(),
                'participations' => (clone $studentAttendances)->whereIn('status', Attendance::ATTENDED)->count(),
                'attendances' => (clone $studentAttendances)->count(),
            ],
            'recentActivities' => RecentActivityResource::many((clone $activityQuery)->latest()->take(5)->get()),
            'topActivities' => RecentActivityResource::many((clone $activityQuery)
                ->withCount(['attendances' => fn ($attendances) => $term->attendances($attendances)])
                ->orderByDesc('attendances_count')->take(5)->get()),
            'analyses' => RollingAverageResource::many($analyses),
            'rollingWindow' => (int) config('attendance_analysis.rolling_window', 5),
            'programs' => ProgramResource::many($this->programs($scope)),
            'filters' => array_filter(['program_id' => $programId]),
            ...$term->props(),
        ]);
    }
}
