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
use App\Models\Activity;
use App\Models\Attendance;
use App\Models\Program;
use App\Models\User;
use App\Services\AttendanceAnalysisService;
use App\Services\AttendanceAnalyticsService;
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
            ->with('activity', 'user.program')
            ->when($participantsOnly, fn ($query) => $query->whereHas('user', fn ($user) => $user->withRole('Participant')))
            ->when($organizerId !== null, fn ($query) => $query->whereHas('activity', fn ($activity) => $activity->where('organizer_id', $organizerId)))
            ->when($filters['activity_id'] ?? null, fn ($query, $id) => $query->where('activity_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['program_id'] ?? null, fn ($query, $id) => $query->whereHas('user', fn ($user) => $user->inProgram((int) $id)))
            ->when($filters['method'] ?? null, fn ($query, $method) => $query->where('verification_method', $method))
            // the period: check-ins in it
            ->tap(fn ($query) => TermFilter::fromRequest($request)->attendances($query));
    }

    public function attendance(AttendanceReportRequest $request, AttendanceAnalyticsService $analytics): Response
    {
        $organizerId = $this->scopeId($request);
        $term = TermFilter::fromRequest($request);

        return Inertia::render('Shared/Reports/Attendance', [
            'attendances' => AttendanceReportResource::many($this->filteredAttendances($request)->get()),
            'activities' => Activity::query()
                ->when($organizerId !== null, fn ($query) => $query->where('organizer_id', $organizerId))
                ->orderBy('title')
                ->get(['id', 'title']),
            'programs' => ProgramResource::many(Program::orderBy('abbreviation')->get()),
            'summary' => $analytics->globalSummary($organizerId, $term->from()?->toDateString(), $term->to()?->toDateString()),
            'filters' => $request->filters(),
            'isAdmin' => $organizerId === null,
            ...$term->props(),
        ]);
    }

    public function activities(ActivityReportRequest $request, AttendanceAnalyticsService $analytics): Response
    {
        $organizerId = $this->scopeId($request);
        $filters = $request->validated();
        $term = TermFilter::fromRequest($request);

        $activities = Activity::with('organizer')
            ->withCount(['attendances' => fn ($attendances) => $attendances
                ->whereIn('status', Attendance::ATTENDED)
                ->whereHas('user', fn ($user) => $user->withRole('Participant'))])
            ->when($organizerId !== null, fn ($query) => $query->where('organizer_id', $organizerId))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->status($status))
            ->when($organizerId === null ? ($filters['organizer_id'] ?? null) : null, fn ($query, $id) => $query->where('organizer_id', $id))
            // open to the program picked
            ->when($filters['program_id'] ?? null, fn ($query, $id) => $query->forPrograms([(int) $id]))
            ->tap(fn ($query) => $term->activities($query))
            ->get();

        $performance = $analytics->activityPerformance($organizerId)->keyBy(fn ($item) => $item['activity']->id);

        return Inertia::render('Shared/Reports/Activities', [
            'activities' => $activities->map(fn (Activity $activity) => ActivityReportResource::one($activity, $performance->get($activity->id)))->values(),
            'programs' => ProgramResource::many(Program::orderBy('abbreviation')->get()),
            'filters' => array_filter(['program_id' => $filters['program_id'] ?? null]),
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
        $programId = $request->integer('program_id') ?: null;
        $programId = $programId && Program::whereKey($programId)->exists() ? $programId : null;

        $activityQuery = Activity::query()
            ->when($organizerId !== null, fn ($query) => $query->where('organizer_id', $organizerId))
            ->when($programId, fn ($query, $id) => $query->forPrograms([$id]))
            ->tap(fn ($query) => $term->activities($query));

        $participantAttendances = Attendance::query()
            ->whereHas('user', fn ($user) => $user->withRole('Participant')->when($programId, fn ($users, $id) => $users->inProgram($id)))
            ->whereIn('activity_id', (clone $activityQuery)->select('id'))
            ->tap(fn ($query) => $term->attendances($query));

        $analyses = $analysisService->dashboardAnalyses($organizerId)
            ->when($programId, fn ($items, $id) => $items->filter(fn (array $item) => (int) $item['user']->program_id === $id)->values());
        // a period: the rolling average over its activity days only
        if ($term->active()) {
            $students = $analyses->pluck('user');
            $analyses = $analysisService
                ->analyzeWithin($students, (clone $activityQuery)->with('schedules')->get(), $term->from() ?? Carbon::create(2000), $term->to() ?? now()->endOfDay())
                ->filter(fn (array $analysis) => $analysis['activities_analyzed'] > 0)
                ->values();
        }

        return Inertia::render('Shared/Reports/Summary', [
            'totals' => [
                'activities' => (clone $activityQuery)->count(),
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
