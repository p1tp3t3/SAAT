<?php

namespace App\Services\Prediction\Stages;

use App\Services\Prediction\PredictionContext;
use Closure;

/**
 * Stage 2: the rolling window, the participant's last `window` activities (config attendance_prediction.rolling_window).
 */
class TakeRollingWindow
{
    public function handle(PredictionContext $context, Closure $next): PredictionContext
    {
        $context->records = $context->history->take(-$context->window)->values();

        return $next($context);
    }
}
