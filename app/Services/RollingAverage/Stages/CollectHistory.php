<?php

namespace App\Services\RollingAverage\Stages;

use App\Models\ActivitySchedule;
use App\Services\RollingAverage\AnalysisContext;
use Closure;

/**
 * Stage 1: the participant's attendance history. Every ended day (that is for them) of an activity open to them counts (an activity
 * of several days is one record per day; with a period, only its days): present = 1, and missed (no check-in) = 0 as an absence.
 */
class CollectHistory
{
    public const SCORES = ['present' => 1.0, 'late' => 1.0, 'absent' => 0.0];

    public function handle(AnalysisContext $context, Closure $next): AnalysisContext
    {
        $checkIns = $context->user->attendances->keyBy(fn ($attendance) => $attendance->activity_schedule_id.'|'.$attendance->slot());

        $context->history = $context->endedActivities
            ->filter(fn (ActivitySchedule $activity) => $activity->isEligibleFor($context->user))
            ->flatMap(function (ActivitySchedule $activity) use ($checkIns, $context) {
                $days = $activity->endedDaysFor($context->user);
                if ($context->period) {
                    [$from, $to] = $context->period;
                    $days = $days->filter(fn ($day) => $day->dateString() >= $from->toDateString() && $day->dateString() <= $to->toDateString())->values();
                }

                return $days->map(function ($day) use ($activity, $checkIns) {
                    $status = $checkIns->get($activity->id.'|'.$day->slot())?->status;
                    // late counts in full (it is attended)
                    $status = in_array($status, ['present', 'late'], true) ? $status : 'absent';

                    return [
                        'title' => $activity->title.($activity->dayCount() > 1 ? ' ('.$activity->dayName($day).')' : ''),
                        'date' => $day->ends_at,
                        'status' => $status,
                        'score' => self::SCORES[$status],
                    ];
                });
            })
            ->sortBy(fn (array $record) => $record['date']?->getTimestamp() ?? 0)
            ->values();

        return $next($context);
    }
}
