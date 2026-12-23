<?php

namespace App\Services\RollingAverage\Stages;

use App\Models\ActivitySchedule;
use App\Services\RollingAverage\AnalysisContext;
use Closure;

/**
 * Stage 1: the student's attendance history, one record per activity (all of its schedules together, however many
 * days each lasts). It counts the activity's ended days that are for them (with a period, only its days):
 *
 *   score = days attended (present or late) / days counted
 *
 * e.g. schedule 1 of 3 days + schedule 2 of 4 days, 6 of the 7 attended: 0.86. Its status: present (every day), late
 * (every day, some late), partial (some days) or absent (none). Its date: its latest day counted.
 */
class CollectHistory
{
    public function handle(AnalysisContext $context, Closure $next): AnalysisContext
    {
        $checkIns = $context->user->attendances->keyBy(fn ($attendance) => $attendance->activity_schedule_id.'|'.$attendance->slot());

        $context->history = $context->endedActivities
            ->filter(fn (ActivitySchedule $schedule) => $schedule->isEligibleFor($context->user))
            // every day of the schedule counted, with what the student did
            ->flatMap(function (ActivitySchedule $schedule) use ($checkIns, $context) {
                $days = $schedule->endedDaysFor($context->user);
                if ($context->period) {
                    [$from, $to] = $context->period;
                    $days = $days->filter(fn ($day) => $day->dateString() >= $from->toDateString() && $day->dateString() <= $to->toDateString())->values();
                }

                return $days->map(fn ($day) => [
                    'schedule' => $schedule,
                    'date' => $day->ends_at,
                    'status' => $checkIns->get($schedule->id.'|'.$day->slot())?->status,
                ]);
            })
            // one record per activity
            ->groupBy(fn (array $day) => $day['schedule']->activity_id ?: 'schedule-'.$day['schedule']->id)
            ->map(function ($days) {
                $attended = $days->whereIn('status', ['present', 'late'])->count();
                $status = match (true) {
                    $attended === 0 => 'absent',
                    $attended < $days->count() => 'partial',
                    $days->contains('status', 'late') => 'late',
                    default => 'present',
                };
                $schedule = $days->first()['schedule'];

                return [
                    'title' => $schedule->series?->title ?? $schedule->title,
                    'date' => $days->max('date'),
                    'status' => $status,
                    'days' => $days->count(),
                    'attended' => $attended,
                    'score' => $attended / $days->count(),
                ];
            })
            ->sortBy(fn (array $record) => $record['date']?->getTimestamp() ?? 0)
            ->values();

        return $next($context);
    }
}
