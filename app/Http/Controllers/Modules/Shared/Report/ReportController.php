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
use App\Support\TermFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    /**
     * Activity organizer id to scope by, or null for administrators (all activities).
     */
    protected function scopeId(Request $request): ?int
    {
        return $request->user()->hasRole('Administrator') ? null : $request->user()->id;
    }

    /**
     * Attendance records matching the validated filters (AttendanceReportRequest) and the period (App\Support\TermFilter:
     * a school year / semester, or a date range), within the user's activities.
     */
    protected function filteredAttendances(AttendanceReportRequest $request, bool $participantsOnly = true): Builder
    {
        $organizerId = $this->scopeId($request);
        $filters = $request->filters();

        return Attendance::query()
            ->with('activity', 'user.program', ...Attendance::KIOSKS)
            ->when($participantsOnly, fn ($query) => $query->whereHas('user', fn ($user) => $user->withRole('Participant')))
            ->when($organizerId !== null, fn ($query) => $query->whereHas('activity', fn ($activity) => $activity->organizedBy($organizerId)))
            ->when($filters['activity_id'] ?? null, fn ($query, $id) => $query->where('activity_schedule_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['program_id'] ?? null, fn ($query, $id) => $query->whereHas('user', fn ($user) => $user->inProgram((int) $id)))
            // the period: check-ins in it
            ->tap(fn ($query) => TermFilter::fromRequest($request)->attendances($query));
    }

    public function attendance(AttendanceReportRequest $request, AttendanceAnalyticsService $analytics): Response
    {
        $organizerId = $this->scopeId($request);
        $term = TermFilter::fromRequest($request);
        $filters = $request->filters();
        // what the cards count
        $scope = [$organizerId, $term->from()?->toDateString(), $term->to()?->toDateString(), $filters['activity_id'] ?? null, $filters['program_id'] ?? null];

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
                'participant' => $item['user']->name,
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
                ->when($organizerId !== null, fn ($query) => $query->organizedBy($organizerId))
                ->get()
                ->sortBy([['title', 'asc'], ['sequence', 'asc']])->values()
                // (schedules of the same activity: with their number)
                ->pipe(fn ($list) => $list->map(fn (ActivitySchedule $activity) => [
                    'id' => $activity->id,
                    'title' => $activity->title.($list->where('activity_id', $activity->activity_id)->count() > 1 ? " - {$activity->schedule_title} ({$activity->schedule_no})" : ''),
                ])->values()),
            'programs' => ProgramResource::many(Program::orderBy('abbreviation')->get()),
            'summary' => fn () => $analytics->globalSummary(...$scope),
            'filters' => $filters,
            'isAdmin' => $organizerId === null,
            ...$term->props(),
        ]);
    }

    public function activities(ActivityReportRequest $request, AttendanceAnalyticsService $analytics): Response
    {
        $organizerId = $this->scopeId($request);
        $filters = $request->validated();
        $term = TermFilter::fromRequest($request);
        ActivityDay::updateStatuses();

        $activities = ActivitySchedule::with('organizer')
            ->when($organizerId !== null, fn ($query) => $query->organizedBy($organizerId))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->status($status))
            ->when($organizerId === null ? ($filters['organizer_id'] ?? null) : null, fn ($query, $id) => $query->organizedBy($id))
            // open to the program picked
            ->when($filters['program_id'] ?? null, fn ($query, $id) => $query->forPrograms([(int) $id]))
            ->tap(fn ($query) => $term->activities($query))
            ->get();

        // the period's days and the program's students only, when picked
        $performance = $analytics->activityPerformance(
            $organizerId, $term->from()?->toDateString(), $term->to()?->toDateString(), isset($filters['program_id']) ? (int) $filters['program_id'] : null,
        )->keyBy(fn ($item) => $item['activity']->id);

        return Inertia::render('Shared/Reports/Activities', [
            'activities' => $activities->map(fn (ActivitySchedule $activity) => ActivityReportResource::one($activity, $performance->get($activity->id)))->values(),
            'programs' => ProgramResource::many(Program::orderBy('abbreviation')->get()),
            'filters' => array_filter(['program_id' => $filters['program_id'] ?? null, 'status' => $filters['status'] ?? null]),
            'isAdmin' => $organizerId === null,
            ...$term->props(),
        ]);
    }

    /**
     * The overview: totals, the rolling average analysis, recent and top activities, in the period (a school year /
     * semester, or a date range) and for a program, when picked.
     */
    public function summary(Request $request, AttendanceAnalysisService $analysisService, AttendanceAnalyticsService $analytics): Response
    {
        $organizerId = $this->scopeId($request);
        $term = TermFilter::fromRequest($request);
        ActivityDay::updateStatuses();
        $programId = $request->integer('program_id') ?: null;
        $programId = $programId && Program::whereKey($programId)->exists() ? $programId : null;

        $activityQuery = ActivitySchedule::query()
            ->when($organizerId !== null, fn ($query) => $query->organizedBy($organizerId))
            ->when($programId, fn ($query, $id) => $query->forPrograms([$id]))
            ->tap(fn ($query) => $term->activities($query));

        $participantAttendances = Attendance::query()
            ->whereHas('user', fn ($user) => $user->withRole('Participant')->when($programId, fn ($users, $id) => $users->inProgram($id)))
            ->whereIn('activity_schedule_id', (clone $activityQuery)->select('id'))
            ->tap(fn ($query) => $term->attendances($query));

        $analyses = $analysisService->dashboardAnalyses($organizerId)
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
                'participations' => (clone $participantAttendances)->whereIn('status', Attendance::ATTENDED)->count(),
                'attendances' => (clone $participantAttendances)->count(),
            ],
            'recentActivities' => RecentActivityResource::many((clone $activityQuery)->latest()->take(5)->get()),
            'topActivities' => RecentActivityResource::many((clone $activityQuery)
                ->withCount(['attendances' => fn ($attendances) => $term->attendances($attendances)])
                ->orderByDesc('attendances_count')->take(5)->get()),
            'analyses' => RollingAverageResource::many($analyses),
            'rollingWindow' => (int) config('attendance_analysis.rolling_window', 5),
            'programs' => ProgramResource::many(Program::orderBy('abbreviation')->get()),
            'filters' => array_filter(['program_id' => $programId]),
            ...$term->props(),
        ]);
    }
}
