<?php

namespace App\Services\RollingAverage\Stages;

use App\Services\RollingAverage\AnalysisContext;
use Closure;

/**
 * Stage 4: the trend, the newer half of the window against the older half. More than `trend_threshold_points`
 * better is improving, worse is declining, else stable.
 */
class DetectTrend
{
    public function handle(AnalysisContext $context, Closure $next): AnalysisContext
    {
        $scores = $context->scores();

        if ($scores->isNotEmpty()) {
            $trend = 'stable';

            if ($scores->count() >= 2) {
                $split = max(1, (int) floor($scores->count() / 2));
                $difference = ($scores->slice($split)->avg() - $scores->take($split)->avg()) * 100;
                $threshold = (float) config('attendance_analysis.trend_threshold_points', 5);
                $trend = $difference > $threshold ? 'improving' : ($difference < -$threshold ? 'declining' : 'stable');
            }

            $context->trend = $trend;
        }

        return $next($context);
    }
}
