<?php

namespace App\Http\Controllers\Modules\Shared\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Shared\Report\ActivityReportRequest;
use App\Http\Requests\Modules\Shared\Report\AttendanceReportRequest;
use App\Http\Resources\Modules\Shared\PredictionResource;
use App\Http\Resources\Modules\Shared\Report\ActivityReportResource;
use App\Http\Resources\Modules\Shared\Report\AttendanceReportResource;
use App\Http\Resources\Modules\Shared\Report\ParticipationReportResource;
use App\Http\Resources\Modules\Shared\Report\RecentActivityResource;
use App\Models\Activity;
use App\Models\Attendance;
use App\Models\Program;
use App\Models\User;
use App\Services\AttendanceAnalyticsService;
use App\Services\AttendancePredictionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    /**
     * Activity manager id to scope by, or null for administrators (all activities).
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
        $managerId = $this->scopeId($request);
        $filters = $request->filters();

        return Attendance::query()
            ->with('activity', 'user.program')
            ->when($participantsOnly, fn ($query) => $query->whereHas('user', fn ($user) => $user->withRole('Participant')))
            ->when($managerId !== null, fn ($query) => $query->whereHas('activity', fn ($activity) => $activity->where('manager_id', $managerId)))
            ->when($filters['activity_id'] ?? null, fn ($query, $id) => $query->where('activity_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['date_from'] ?? null, fn ($query, $date) => $query->whereDate('check_in_time', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, $date) => $query->whereDate('check_in_time', '<=', $date))
            ->when($filters['program_id'] ?? null, fn ($query, $id) => $query->whereHas('user', fn ($user) => $user->inProgram((int) $id)))
            ->when($filters['method'] ?? null, fn ($query, $method) => $query->where('verification_method', $method));
    }

    public function attendance(AttendanceReportRequest $request, AttendanceAnalyticsService $analytics): Response
    {
        $managerId = $this->scopeId($request);
        $filters = $request->filters();

        return Inertia::render('Shared/Reports/Attendance', [
            'attendances' => AttendanceReportResource::many($this->filteredAttendances($request)->get()),
            'activities' => Activity::query()
                ->when($managerId !== null, fn ($query) => $query->where('manager_id', $managerId))
                ->get(['id', 'title']),
            'programs' => Program::orderBy('abbreviation')->get(['id', 'abbreviation']),
            'summary' => $analytics->globalSummary($managerId, $filters['date_from'] ?? null, $filters['date_to'] ?? null),
            'filters' => $filters,
            'isAdmin' => $managerId === null,
        ]);
    }

    public function activities(ActivityReportRequest $request, AttendanceAnalyticsService $analytics): Response
    {
        $managerId = $this->scopeId($request);
        $filters = $request->validated();

        $activities = Activity::with('manager')
            ->withCount(['attendances' => fn ($attendances) => $attendances
                ->where('status', 'present')
                ->whereHas('user', fn ($user) => $user->withRole('Participant'))])
            ->when($managerId !== null, fn ($query) => $query->where('manager_id', $managerId))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->status($status))
            ->when($managerId === null ? ($filters['manager_id'] ?? null) : null, fn ($query, $id) => $query->where('manager_id', $id))
            ->get();

        $performance = $analytics->activityPerformance($managerId)->keyBy(fn ($item) => $item['activity']->id);

        return Inertia::render('Shared/Reports/Activities', [
            'activities' => $activities->map(fn (Activity $activity) => ActivityReportResource::one($activity, $performance->get($activity->id)))->values(),
            'isAdmin' => $managerId === null,
        ]);
    }

    public function participation(Request $request, AttendanceAnalyticsService $analytics): Response
    {
        $managerId = $this->scopeId($request);

        $users = User::with('program', 'roles', 'userProgram')
            ->withRole('Participant')
            ->withCount(['attendances' => fn ($attendances) => $attendances->where('status', 'present')])
            ->when($managerId !== null, fn ($query) => $query->whereHas('attendances.activity', fn ($activity) => $activity->where('manager_id', $managerId)))
            ->get();

        return Inertia::render('Shared/Reports/Participation', [
            'users' => $users->map(fn (User $user) => ParticipationReportResource::one($user, $analytics->participantStats($user)))->values(),
            'isAdmin' => $managerId === null,
        ]);
    }

    public function summary(Request $request, AttendancePredictionService $predictionService, AttendanceAnalyticsService $analytics): Response
    {
        $managerId = $this->scopeId($request);
        $activityQuery = Activity::query()->when($managerId !== null, fn ($query) => $query->where('manager_id', $managerId));

        $participantAttendances = Attendance::query()
            ->whereHas('user', fn ($user) => $user->withRole('Participant'))
            ->whereIn('activity_id', (clone $activityQuery)->select('id'));

        $predictions = $predictionService->dashboardPredictions($managerId);

        return Inertia::render('Shared/Reports/Summary', [
            'totals' => [
                'activities' => (clone $activityQuery)->count(),
                'active' => (clone $activityQuery)->status('active')->count(),
                'users' => User::count(),
                'participations' => (clone $participantAttendances)->where('status', 'present')->count(),
                'attendances' => (clone $participantAttendances)->count(),
            ],
            'recentActivities' => RecentActivityResource::many((clone $activityQuery)->latest()->take(5)->get()),
            'topActivities' => RecentActivityResource::many((clone $activityQuery)->withCount('attendances')->orderByDesc('attendances_count')->take(5)->get()),
            'predictions' => PredictionResource::many($predictions),
            'rollingWindow' => (int) config('attendance_prediction.rolling_window', 5),
        ]);
    }

    public function exportAttendance(AttendanceReportRequest $request)
    {
        $attendances = $this->filteredAttendances($request, false)->get();
        $filename = 'attendance_report_'.now()->format('Y-m-d_H-i-s').'.csv';

        return response()->streamDownload(function () use ($attendances) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Activity', 'User', 'Program', 'Check-in Time', 'Check-out Time', 'Status', 'Method', 'Distance']);

            foreach ($attendances as $attendance) {
                fputcsv($output, [
                    $attendance->activity?->title,
                    $attendance->user?->name,
                    $attendance->user?->program?->abbreviation,
                    $attendance->check_in_time,
                    $attendance->check_out_time,
                    $attendance->status,
                    $attendance->verification_method,
                    $attendance->distance_from_event,
                ]);
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
