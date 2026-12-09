<?php

namespace App\Services\RollingAverage\Stages;

use App\Services\RollingAverage\AnalysisContext;
use Closure;

/**
 * Stage 6: the attendance alert. A participant is flagged when their rolling (moving) average attendance,
 * (x1 + x2 + ... + xn) / n over the last n activities (stage 3), falls below the threshold
 * (attendance_analysis.alert_threshold, 75%), once they have enough history (alert_min_activities).
 * Declining participation (stage 4) is named in the reason, so staff also see students heading toward it.
 */
class FlagBelowThreshold
{
    public function handle(AnalysisContext $context, Closure $next): AnalysisContext
    {
        $threshold = (float) config('attendance_analysis.alert_threshold', 75);
        $context->threshold = $threshold;

        $enough = $context->count() >= (int) config('attendance_analysis.alert_min_activities', 3);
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
