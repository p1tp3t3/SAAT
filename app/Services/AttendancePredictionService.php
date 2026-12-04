<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\User;
use App\Services\Prediction\PredictionContext;
use App\Services\Prediction\Stages\ClassifyRisk;
use App\Services\Prediction\Stages\CollectHistory;
use App\Services\Prediction\Stages\ComputeRollingAverage;
use App\Services\Prediction\Stages\ComputeWeightedAverage;
use App\Services\Prediction\Stages\DetectTrend;
use App\Services\Prediction\Stages\FlagBelowThreshold;
use App\Services\Prediction\Stages\PredictAttendance;
use App\Services\Prediction\Stages\TakeRollingWindow;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Collection;

/**
 * Attendance predictions per participant: a rolling-average pipeline (config/attendance_prediction.php).
 *
 *   history → rolling window → rolling average → weighted average → trend → prediction → risk
 *
 * Each stage is a class in App\Services\Prediction\Stages that fills in the PredictionContext.
 */
class AttendancePredictionService
{
    /** The stages, in order. */
    public const PIPELINE = [
        CollectHistory::class,
        TakeRollingWindow::class,
        ComputeRollingAverage::class,
        ComputeWeightedAverage::class,
        DetectTrend::class,
        PredictAttendance::class,
        ClassifyRisk::class,
        FlagBelowThreshold::class,
    ];

    public function __construct(private Pipeline $pipeline) {}

    /** One participant's prediction (see analyzeMany). */
    public function analyzeUser(User $user, ?int $window = null): array
    {
        return $this->analyzeMany(collect([$user]), $window)->first();
    }

    /**
     * Predictions for several participants (load their attendances, program and currentEnrollment beforehand).
     */
    public function analyzeMany(Collection $users, ?int $window = null): Collection
    {
        $window ??= max(1, (int) config('attendance_prediction.rolling_window', 5));
        $ended = $this->endedActivities();

        return $users->map(fn (User $user) => $this->pipeline
            ->send(new PredictionContext($user, $ended, $window))
            ->through(self::PIPELINE)
            ->thenReturn()
            ->toArray())
            ->values();
    }

    /**
     * The participants with attendance history (for activity managers: those their ended activities were open to).
     */
    public function dashboardPredictions(?int $managerId = null): Collection
    {
        $students = User::query()
            ->with(['program', 'roles', 'userProgram', 'currentEnrollment', 'attendances'])
            ->whereHas('roles', fn ($roles) => $roles->where('name', 'Participant'))
            ->orderBy('name')
            ->get();

        if ($managerId !== null) {
            $theirs = $this->endedActivities()->where('manager_id', $managerId);
            $students = $students->filter(fn (User $student) => $theirs->contains(fn (Activity $activity) => $activity->isEligibleFor($student)));
        }

        return $this->analyzeMany($students)->filter(fn (array $prediction) => $prediction['activities_analyzed'] > 0)->values();
    }

    /** Activities with at least one day that has ended, cancelled ones left out. */
    protected function endedActivities(): Collection
    {
        // started ones too: an activity of several days counts its days that have ended (CollectHistory)
        return Activity::query()
            ->with('schedules')
            ->status(['pending', 'active', 'completed'])
            ->startedBefore(now())
            ->get()
            ->filter(fn (Activity $activity) => $activity->endedDays()->isNotEmpty())
            ->values();
    }
}
