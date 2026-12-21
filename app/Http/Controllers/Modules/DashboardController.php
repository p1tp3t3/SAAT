<?php

namespace App\Http\Controllers\Modules;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Modules\Participant\ParticipantController;
use App\Http\Controllers\Modules\ProgramHead\ProgramHeadController;
use App\Http\Resources\Modules\Admin\ActivityLogResource;
use App\Http\Resources\Modules\Shared\RollingAverageResource;
use App\Models\ActivityLog;
use App\Models\ActivitySchedule;
use App\Models\Program;
use App\Models\Role;
use App\Models\User;
use App\Services\AttendanceAnalysisService;
use App\Services\AttendanceAnalyticsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /** Roles in priority order: someone with several roles gets the first one's dashboard. */
    private const ROLES = ['Administrator', 'Activity Organizer', 'Program Head', 'Participant'];

    /**
     * /dashboard: the page depends on the signed-in user's role.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $role = collect(self::ROLES)->first(fn (string $role) => $user->hasRole($role));

        switch ($role) {
            case 'Administrator':
                return app()->call([$this, 'admin']);

            case 'Activity Organizer':
                return app()->call([$this, 'staff'], ['user' => $user]);

            case 'Program Head':
                return app()->call([app(ProgramHeadController::class), 'dashboard']);

            case 'Participant':
                return app()->call([app(ParticipantController::class), 'index']);

            default:
                abort(403);
        }
    }

    /**
     * Administrator dashboard: the system, not the activities (those are the activity organizers'):
     * accounts by role, active / deactivated, sign-ins and failed sign-ins today, and the latest activity log.
     */
    public function admin(): Response
    {
        $today = fn () => ActivityLog::whereDate('created_at', today());

        return Inertia::render('Admin/Dashboard', [
            'stats' => [
                'total_users' => User::count(),
                'active_users' => User::where('activate', true)->count(),
                'inactive_users' => User::where('activate', false)->count(),
                'programs' => Program::count(),
                'sign_ins_today' => $today()->where('action', 'login')->count(),
                'failed_sign_ins_today' => $today()->whereIn('action', ['login.failed', 'login.refused'])->count(),
                'changes_today' => $today()->where('category', '!=', 'auth')->count(),
            ],
            'roles' => Role::query()->whereNot('name', 'Administrator')->withCount('users')->orderBy('id')->get()
                ->map(fn (Role $role) => ['role' => $role->name, 'name' => $role->display_name ?? $role->name, 'count' => $role->users_count])
                ->values(),
            'recentActivity' => ActivityLogResource::many(ActivityLog::with('user.roles')->latest('created_at')->latest('id')->limit(8)->get()),
            'failedSignIns' => ActivityLogResource::many(
                ActivityLog::with('user.roles')->whereIn('action', ['login.failed', 'login.refused'])->latest('created_at')->latest('id')->limit(5)->get()
            ),
        ]);
    }

    /**
     * Activity organizer dashboard: their own activities, attendance and analyses.
     */
    public function staff(User $user, AttendanceAnalyticsService $analytics, AttendanceAnalysisService $analysisService): Response
    {
        $organizerId = $user->id;

        $activities = ActivitySchedule::query()->organizedBy($user->id)->get();

        $eligibleParticipantCount = User::query()
            ->with('roles', 'latestEnrollment', 'enrollments')
            ->withRole('Participant')
            ->get()
            ->filter(fn (User $participant) => $activities->contains(
                fn (ActivitySchedule $activity) => $activity->isEligibleFor($participant)
            ))
            ->count();

        $analyticsSummary = $analytics->globalSummary($organizerId);
        $programPerformance = $analytics->programPerformance($organizerId);
        // the latest activities that have taken place (upcoming ones have no attendance to show yet)
        $heldActivities = $analytics->activityPerformance($organizerId)->filter(fn (array $item) => $item['attendance_rate'] !== null);
        $activityPerformance = $heldActivities->take(5);
        // the rolling average analysis of each participant (the page counts those below the threshold)
        $analyses = RollingAverageResource::many($analysisService->dashboardAnalyses($organizerId));

        return Inertia::render('ActivityOrganizer/Dashboard', [
            'stats' => [
                'total_activities' => ActivitySchedule::countActivities($activities),
                'schedules' => $activities->count(),
                'participants' => $eligibleParticipantCount,
                'attendance_rate' => $analyticsSummary['attendance_rate'],
            ],
            'analyticsSummary' => $analyticsSummary,
            'analyses' => $analyses,
            // the attendance rate of the latest activities that have taken place, oldest first (a line chart)
            'attendanceTrend' => $heldActivities->take(8)->reverse()->map(fn (array $item) => [
                'id' => $item['activity']->id,
                'title' => $item['activity']->title,
                'date' => $item['activity']->start_date?->format('M d'),
                'attendance_rate' => $item['attendance_rate'],
                'present' => $item['present'],
                'expected' => $item['expected'],
            ])->values(),
            'programsNeedingAttention' => $programPerformance
                ->filter(fn ($item) => $item['attendance_rate'] !== null)
                ->sortBy('attendance_rate')
                ->take(5)
                ->map(fn ($item) => [
                    'id' => $item['program']->id,
                    'abbreviation' => $item['program']->abbreviation,
                    'attendance_rate' => $item['attendance_rate'],
                ])
                ->values(),
            'activityPerformance' => $activityPerformance->map(function ($item) {
                $activity = $item['activity'];
                // its days that take place (not cancelled; up to its archiving), and those already held (dates: a date
                // with several time slots counts once)
                $days = $activity->days()->filter(fn ($day) => $activity->takesPlace($day))->values();
                $first = $days->first()?->starts_at;
                $last = $days->last()?->starts_at;

                return [
                    'id' => $activity->id,
                    'key' => $activity->getRouteKey(),
                    'title' => $activity->title,
                    'schedule' => $activity->schedule_title,
                    'dates' => $first ? ($first->isSameDay($last) ? $first->format('M d, Y') : $first->format('M d').' - '.$last->format('M d, Y')) : null,
                    'first_date' => $first?->timestamp,
                    'days_held' => $activity->endedDays()->map->dateString()->unique()->count(),
                    'days_total' => $days->map->dateString()->unique()->count(),
                    'archived' => $activity->isArchived(),
                    'expected' => $item['expected'],
                    'attended' => $item['present'],
                    'absent' => $item['absent'],
                    'attendance_rate' => $item['attendance_rate'],
                ];
            })->values(),
        ]);
    }
}
