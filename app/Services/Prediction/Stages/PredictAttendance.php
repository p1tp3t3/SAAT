<?php

namespace App\Services\Prediction\Stages;

use App\Services\Prediction\PredictionContext;
use Closure;

/**
 * Stage 6: the prediction, the weighted rolling average plus the trend adjustment, kept within 0-100.
 */
class PredictAttendance
{
    public function handle(PredictionContext $context, Closure $next): PredictionContext
    {
        if ($context->weightedAverage !== null) {
            $context->prediction = max(0, min(100, $context->weightedAverage + $context->trendAdjustment));
        }

        return $next($context);
    }
}
