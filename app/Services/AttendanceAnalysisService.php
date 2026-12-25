<?php

namespace App\Services;

use App\Models\ActivitySchedule;
use App\Models\User;
use App\Services\RollingAverage\AnalysisContext;
use App\Services\RollingAverage\Stages\CollectHistory;
use App\Services\RollingAverage\Stages\ComputeRollingAverage;
use App\Services\RollingAverage\Stages\DetectTrend;
use App\Services\RollingAverage\Stages\FlagBelowThreshold;
use App\Services\RollingAverage\Stages\SummarizePattern;
use App\Services\RollingAverage\Stages\TakeRollingWindow;
use App\Support\ReportScope;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The rolling average analysis of each student's attendance (config/attendance_analysis.php): data analytics
 * of what already happened, no prediction.
 *
 *   history → rolling window → rolling (moving) average → trend → pattern → below-threshold flag
 *
 * Each stage is a class in App\Services\RollingAverage\Stages that fills in the AnalysisContext.
 */
class AttendanceAnalysisService
{
    /** The stages, in order. */
    public const PIPELINE = [
        CollectHistory::class,
        TakeRollingWindow::class,
        ComputeRollingAverage::class,
        DetectTrend::class,
        SummarizePattern::class,
        FlagBelowThreshold::class,
    ];

    public function __construct(private Pipeline $pipeline) {}

    /** One student's analysis (see analyzeMany). */
    public function analyzeUser(User $user, ?int $window = null): array
    {
        return $this->analyzeMany(collect([$user]), $window)->first();
    }

    /**
     * The analysis of several students (load their attendances, program and currentEnrollment beforehand).
     */
    public function analyzeMany(Collection $users, ?int $window = null): Collection
    {
        $window ??= max(1, (int) config('attendance_analysis.rolling_window', 5));
        $ended = $this->endedActivities();

        return $users->map(fn (User $user) => $this->pipeline
            ->send(new AnalysisContext($user, $ended, $window))
            ->through(self::PIPELINE)
            ->thenReturn()
            ->toArray())
            ->values();
    }

    /**
     * The analysis of these students over these activities' days in a period only (a report: the activities in
     * the user's scope, the report's period). Load their attendances, program and currentEnrollment beforehand.
     */
    public function analyzeWithin(Collection $users, Collection $activities, Carbon $from, Carbon $to, ?int $window = null): Collection
    {
        $window ??= max(1, (int) config('attendance_analysis.rolling_window', 5));
        $ended = $activities->filter(fn (ActivitySchedule $activity) => $activity->status !== 'cancelled' && $activity->endedDays()->isNotEmpty())->values();

        return $users->map(fn (User $user) => $this->pipeline
            ->send(new AnalysisContext($user, $ended, $window, [$from, $to]))
            ->through(self::PIPELINE)
            ->thenReturn()
            ->toArray())
            ->values();
    }

    /**
     * The students with attendance history (for activity organizers: those their ended activities were open to).
     */
    public function dashboardAnalyses(ReportScope|int|null $organizerId = null): Collection
    {
        $scope = ReportScope::of($organizerId);
        $students = User::query()
            ->with(['program', 'roles', 'latestEnrollment', 'currentEnrollment', 'enrollments', 'attendances'])
            ->whereHas('roles', fn ($roles) => $roles->where('name', 'Student'))
            ->tap(fn ($query) => $scope->students($query))
            ->orderByName()
            ->get();

        if (! $scope->all()) {
            // the students of the scope's activities that have ended
            $ids = $scope->activities(ActivitySchedule::query())->pluck('activity_schedules.id');
            $theirs = $this->endedActivities()->whereIn('id', $ids);
            $students = $students->filter(fn (User $student) => $theirs->contains(fn (ActivitySchedule $activity) => $activity->isEligibleFor($student)));
        }

        return $this->analyzeMany($students)->filter(fn (array $analysis) => $analysis['activities_analyzed'] > 0)->values();
    }

    /** Activities with at least one day that has ended, cancelled ones left out. */
    protected function endedActivities(): Collection
    {
        // started ones too: an activity of several days counts its days that have ended (CollectHistory)
        return ActivitySchedule::query()
            ->with('activityDays', 'series')
            ->status(['pending', 'active', 'completed'])
            ->startedBefore(now())
            ->get()
            ->filter(fn (ActivitySchedule $activity) => $activity->endedDays()->isNotEmpty())
            ->values();
    }
}
