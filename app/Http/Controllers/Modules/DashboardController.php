<?php

namespace App\Http\Controllers\Modules;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Modules\Participant\ParticipantController;
use App\Http\Controllers\Modules\ProgramHead\ProgramHeadController;
use App\Http\Resources\Modules\Admin\ActivityLogResource;
use App\Http\Resources\Modules\Shared\PredictionResource;
use App\Models\Activity;
use App\Models\ActivityLog;
use App\Models\Program;
use App\Models\Role;
use App\Models\User;
use App\Services\AttendanceAnalyticsService;
use App\Services\AttendancePredictionService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /** Roles in priority order: someone with several roles gets the first one's dashboard. */
    private const ROLES = ['Administrator', 'Activity Manager', 'Program Head', 'Participant'];

    /**
     * /dashboard: the page depends on the signed-in user's role.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $role = collect(self::ROLES)->first(fn (string $role) => $user->hasRole($role));

        switch ($role) {
            case 'Administrator':
                return $this->admin();

            case 'Activity Manager':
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
     * Administrator dashboard: the system, not the activities (those are the activity managers'):
     * accounts by role, active / deactivated, sign-ins and failed sign-ins today, and the latest activity log.
     */
    public function admin(): Response
    {
        $today = fn () => ActivityLog::whereDate('created_at', today());

        return Inertia::render('Admin/Dashboard', [
            'stats' => [
                'total_users' => User::count(),
                'active_users' => User::where('is_active', true)->count(),
                'inactive_users' => User::where('is_active', false)->count(),
                'programs' => Program::count(),
                'sign_ins_today' => $today()->where('action', 'login')->count(),
                'failed_sign_ins_today' => $today()->whereIn('action', ['login.failed', 'login.refused'])->count(),
                'changes_today' => $today()->where('category', '!=', 'auth')->count(),
            ],
            'roles' => Role::query()->withCount('users')->orderBy('id')->get()
                ->map(fn (Role $role) => ['role' => $role->name, 'name' => $role->display_name ?? $role->name, 'count' => $role->users_count])
                ->values(),
            'recentActivity' => ActivityLogResource::many(ActivityLog::with('user.roles')->latest('created_at')->latest('id')->limit(8)->get()),
            'failedSignIns' => ActivityLogResource::many(
                ActivityLog::with('user.roles')->whereIn('action', ['login.failed', 'login.refused'])->latest('created_at')->latest('id')->limit(5)->get()
            ),
        ]);
    }

    /**
     * Activity manager dashboard: their own activities, attendance and predictions.
     */
    public function staff(User $user, AttendanceAnalyticsService $analytics, AttendancePredictionService $predictionsService): Response
    {
        $managerId = $user->id;

        $activities = Activity::query()->where('manager_id', $user->id)->get();

        $eligibleParticipantCount = User::query()
            ->with('roles', 'userProgram')
            ->withRole('Participant')
            ->get()
            ->filter(fn (User $participant) => $activities->contains(
                fn (Activity $activity) => $activity->isEligibleFor($participant)
            ))
            ->count();

        $analyticsSummary = $analytics->globalSummary($managerId);
        $programPerformance = $analytics->programPerformance($managerId);
        // the latest activities that have taken place (upcoming ones have no attendance to show yet)
        $activityPerformance = $analytics->activityPerformance($managerId)->filter(fn (array $item) => $item['attendance_rate'] !== null)->take(5);
        // the rolling-average prediction of each participant (the page counts the high-risk ones)
        $predictions = PredictionResource::many($predictionsService->dashboardPredictions($managerId));

        return Inertia::render('ActivityManager/Dashboard', [
            'stats' => [
                'total_activities' => $activities->count(),
                'total_users' => User::count(),
                'total_programs' => Program::count(),
                'total_managers' => User::withRole('Activity Manager')->count(),
                'participants' => $eligibleParticipantCount,
                'attendance_rate' => $analyticsSummary['attendance_rate'],
            ],
            'analyticsSummary' => $analyticsSummary,
            'predictions' => $predictions,
            'attendanceTrend' => $analytics->trend($managerId)->values(),
            'programsNeedingAttention' => $programPerformance
                ->filter(fn ($item) => $item['attendance_rate'] !== null)
                ->sortBy('attendance_rate')
                ->take(5)
                ->map(fn ($item) => [
                    'abbreviation' => $item['program']->abbreviation,
                    'attendance_rate' => $item['attendance_rate'],
                ])
                ->values(),
            'activityPerformance' => $activityPerformance->map(fn ($item) => [
                'id' => $item['activity']->id,
                'title' => $item['activity']->title,
                'expected' => $item['expected'],
                'attended' => $item['present'],
                'attendance_rate' => $item['attendance_rate'],
            ])->values(),
        ]);
    }
}
