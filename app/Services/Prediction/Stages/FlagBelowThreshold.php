<?php

namespace App\Services\Prediction\Stages;

use App\Services\Prediction\PredictionContext;
use Closure;

/**
 * Stage 8: the attendance alert. A participant is flagged when their rolling (moving) average attendance,
 * (x1 + x2 + ... + xn) / n over the last n activities (stage 3), falls below the threshold
 * (attendance_prediction.alert_threshold, 75%), once they have enough history (alert_min_activities).
 * Declining participation (stage 5) is named in the reason, so staff also see students heading toward it.
 */
class FlagBelowThreshold
{
    public function handle(PredictionContext $context, Closure $next): PredictionContext
    {
        $threshold = (float) config('attendance_prediction.alert_threshold', 75);
        $context->threshold = $threshold;

        $enough = $context->count() >= (int) config('attendance_prediction.alert_min_activities', 3);
        $context->belowThreshold = $enough && $context->rollingAverage !== null && $context->rollingAverage < $threshold;

        if ($context->belowThreshold) {
            $context->flagReason = 'Moving average attendance of '.round($context->rollingAverage, 2).'% over the last '.$context->count()
                .' activities is below the '.round($threshold).'% threshold'
                .($context->trend === 'declining' ? ', and participation is declining.' : '.');
        } elseif ($enough && $context->trend === 'declining') {
            $context->flagReason = 'Participation is declining, though the moving average is still at or above '.round($threshold).'%.';
        }

        return $next($context);
    }
}
