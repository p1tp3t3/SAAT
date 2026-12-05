<?php

namespace App\Http\Controllers\Modules\Shared\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Shared\Report\ActivityReportRequest;
use App\Http\Requests\Modules\Shared\Report\AttendanceReportRequest;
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
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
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
     * Attendance records matching the validated filters (AttendanceReportRequest), within the user's activities.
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
            ->when($filters['date_from'] ?? null, fn ($query, $date) => $query->whereDate('check_in_time', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, $date) => $query->whereDate('check_in_time', '<=', $date))
            ->when($filters['program_id'] ?? null, fn ($query, $id) => $query->whereHas('user', fn ($user) => $user->inProgram((int) $id)))
            ->when($filters['method'] ?? null, fn ($query, $method) => $query->where('verification_method', $method))
            // the School Year / Semester dropdowns: check-ins in it
            ->tap(fn ($query) => TermFilter::fromRequest($request)->attendances($query));
    }

    public function attendance(AttendanceReportRequest $request, AttendanceAnalyticsService $analytics): Response
    {
        $organizerId = $this->scopeId($request);
        $filters = $request->filters();

        return Inertia::render('Shared/Reports/Attendance', [
            'attendances' => AttendanceReportResource::many($this->filteredAttendances($request)->get()),
            'activities' => Activity::query()
                ->when($organizerId !== null, fn ($query) => $query->where('organizer_id', $organizerId))
                ->get(['id', 'title']),
            'programs' => Program::orderBy('abbreviation')->get(['id', 'abbreviation']),
            'summary' => $analytics->globalSummary($organizerId, $filters['date_from'] ?? null, $filters['date_to'] ?? null),
            'filters' => $filters,
            'isAdmin' => $organizerId === null,
            ...TermFilter::fromRequest($request)->props(),
        ]);
    }

    public function activities(ActivityReportRequest $request, AttendanceAnalyticsService $analytics): Response
    {
        $organizerId = $this->scopeId($request);
        $filters = $request->validated();

        $activities = Activity::with('organizer')
            ->withCount(['attendances' => fn ($attendances) => $attendances
                ->whereIn('status', Attendance::ATTENDED)
                ->whereHas('user', fn ($user) => $user->withRole('Participant'))])
            ->when($organizerId !== null, fn ($query) => $query->where('organizer_id', $organizerId))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->status($status))
            ->when($organizerId === null ? ($filters['organizer_id'] ?? null) : null, fn ($query, $id) => $query->where('organizer_id', $id))
            ->tap(fn ($query) => TermFilter::fromRequest($request)->activities($query))
            ->get();

        $performance = $analytics->activityPerformance($organizerId)->keyBy(fn ($item) => $item['activity']->id);

        return Inertia::render('Shared/Reports/Activities', [
            'activities' => $activities->map(fn (Activity $activity) => ActivityReportResource::one($activity, $performance->get($activity->id)))->values(),
            'isAdmin' => $organizerId === null,
            ...TermFilter::fromRequest($request)->props(),
        ]);
    }

    public function summary(Request $request, AttendanceAnalysisService $analysisService, AttendanceAnalyticsService $analytics): Response
    {
        $organizerId = $this->scopeId($request);
        $activityQuery = Activity::query()->when($organizerId !== null, fn ($query) => $query->where('organizer_id', $organizerId));

        $participantAttendances = Attendance::query()
            ->whereHas('user', fn ($user) => $user->withRole('Participant'))
            ->whereIn('activity_id', (clone $activityQuery)->select('id'));

        $analyses = $analysisService->dashboardAnalyses($organizerId);

        return Inertia::render('Shared/Reports/Summary', [
            'totals' => [
                'activities' => (clone $activityQuery)->count(),
                'active' => (clone $activityQuery)->status('active')->count(),
                'users' => User::count(),
                'participations' => (clone $participantAttendances)->whereIn('status', Attendance::ATTENDED)->count(),
                'attendances' => (clone $participantAttendances)->count(),
            ],
            'recentActivities' => RecentActivityResource::many((clone $activityQuery)->latest()->take(5)->get()),
            'topActivities' => RecentActivityResource::many((clone $activityQuery)->withCount('attendances')->orderByDesc('attendances_count')->take(5)->get()),
            'analyses' => RollingAverageResource::many($analyses),
            'rollingWindow' => (int) config('attendance_analysis.rolling_window', 5),
        ]);
    }

    /** The attendance report as a PDF, with the same filters as the report page. */
    public function exportAttendance(AttendanceReportRequest $request)
    {
        // a PDF of a few thousand rows needs more than PHP's usual 128 MB
        ini_set('memory_limit', '1024M');
        set_time_limit(300);

        $filters = $request->filters();
        $attendances = $this->filteredAttendances($request, false)->orderBy('check_in_time')->get();
        // attended: present or late (late counts in full)
        $present = $attendances->whereIn('status', Attendance::ATTENDED)->count();
        $from = isset($filters['date_from']) ? Carbon::parse($filters['date_from'])->format('M d, Y') : null;
        $to = isset($filters['date_to']) ? Carbon::parse($filters['date_to'])->format('M d, Y') : null;

        $pdf = Pdf::loadView('reports.attendance', [
            'attendances' => $attendances,
            'totals' => [
                'records' => $attendances->count(),
                'present' => $present,
                'late' => $attendances->where('status', 'late')->count(),
                'absent' => $attendances->where('status', 'absent')->count(),
                'rate' => $attendances->isEmpty() ? '0%' : round($present / $attendances->count() * 100, 1).'%',
            ],
            'period' => match (true) {
                $from && $to => "{$from} - {$to}",
                (bool) $from => "From {$from}",
                (bool) $to => "Until {$to}",
                default => 'All dates',
            },
            'activity' => isset($filters['activity_id']) ? Activity::find($filters['activity_id'])?->title : null,
            'program' => isset($filters['program_id']) ? Program::find($filters['program_id'])?->abbreviation : null,
            'generatedAt' => now(),
            'generatedBy' => $request->user()->name,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('attendance_report_'.now()->format('Y-m-d_H-i-s').'.pdf');
    }
}
