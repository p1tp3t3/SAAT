<?php

namespace App\Services\RollingAverage\Stages;

use App\Models\Activity;
use App\Services\RollingAverage\AnalysisContext;
use Closure;

/**
 * Stage 1: the participant's attendance history. Every ended day of an activity open to them counts (an activity
 * of several days is one record per day): present = 1, and missed (no check-in) = 0 as an absence.
 */
class CollectHistory
{
    public const SCORES = ['present' => 1.0, 'late' => 1.0, 'absent' => 0.0];

    public function handle(AnalysisContext $context, Closure $next): AnalysisContext
    {
        $checkIns = $context->user->attendances->keyBy(fn ($attendance) => $attendance->activity_id.'|'.$attendance->dayDate());

        $context->history = $context->endedActivities
            ->filter(fn (Activity $activity) => $activity->isEligibleFor($context->user))
            ->flatMap(function (Activity $activity) use ($checkIns) {
                $days = $activity->endedDays();

                return $days->map(function ($day, $index) use ($activity, $checkIns) {
                    $status = $checkIns->get($activity->id.'|'.$day->dateString())?->status;
                    // late counts in full (it is attended)
                    $status = in_array($status, ['present', 'late'], true) ? $status : 'absent';

                    return [
                        'title' => $activity->title.($activity->dayCount() > 1 ? ' (Day '.($index + 1).')' : ''),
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
