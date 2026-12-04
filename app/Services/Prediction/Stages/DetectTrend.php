<?php

namespace App\Services\Prediction\Stages;

use App\Services\Prediction\PredictionContext;
use Closure;

/**
 * Stage 5: the trend, the newer half of the window against the older half. More than `trend_threshold_points`
 * better is improving, worse is declining, else stable; each comes with its adjustment (trend_adjustments).
 */
class DetectTrend
{
    public function handle(PredictionContext $context, Closure $next): PredictionContext
    {
        $scores = $context->scores();

        if ($scores->isNotEmpty()) {
            $trend = 'stable';

            if ($scores->count() >= 2) {
                $split = max(1, (int) floor($scores->count() / 2));
                $difference = ($scores->slice($split)->avg() - $scores->take($split)->avg()) * 100;
                $threshold = (float) config('attendance_prediction.trend_threshold_points', 5);
                $trend = $difference > $threshold ? 'improving' : ($difference < -$threshold ? 'declining' : 'stable');
            }

            $context->trend = $trend;
            $context->trendAdjustment = (float) config("attendance_prediction.trend_adjustments.{$trend}", 0);
        }

        return $next($context);
    }
}
