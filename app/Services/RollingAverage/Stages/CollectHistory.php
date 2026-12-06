<?php

namespace App\Services\RollingAverage\Stages;

use App\Models\Activity;
use App\Services\RollingAverage\AnalysisContext;
use Closure;

/**
 * Stage 1: the participant's attendance history. Every ended day of an activity open to them counts (an activity
 * of several days is one record per day; with a period, only its days): present = 1, and missed (no check-in) = 0 as an absence.
 */
class CollectHistory
{
    public const SCORES = ['present' => 1.0, 'late' => 1.0, 'absent' => 0.0];

    public function handle(AnalysisContext $context, Closure $next): AnalysisContext
    {
        $checkIns = $context->user->attendances->keyBy(fn ($attendance) => $attendance->activity_id.'|'.$attendance->dayDate());

        $context->history = $context->endedActivities
            ->filter(fn (Activity $activity) => $activity->isEligibleFor($context->user))
            ->flatMap(function (Activity $activity) use ($checkIns, $context) {
                $days = $activity->endedDays();
                // the day number is its place among all the activity's days, also when a period leaves some out
                $numbers = $activity->days()->values()->mapWithKeys(fn ($day, $index) => [$day->id => $index + 1]);
                if ($context->period) {
                    [$from, $to] = $context->period;
                    $days = $days->filter(fn ($day) => $day->dateString() >= $from->toDateString() && $day->dateString() <= $to->toDateString())->values();
                }

                return $days->map(function ($day) use ($activity, $checkIns, $numbers) {
                    $status = $checkIns->get($activity->id.'|'.$day->dateString())?->status;
                    // late counts in full (it is attended)
                    $status = in_array($status, ['present', 'late'], true) ? $status : 'absent';

                    return [
                        'title' => $activity->title.($activity->dayCount() > 1 ? ' (Day '.($numbers[$day->id] ?? 1).')' : ''),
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
