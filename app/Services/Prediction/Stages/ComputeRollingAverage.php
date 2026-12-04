<?php

namespace App\Services\Prediction\Stages;

use App\Services\Prediction\PredictionContext;
use Closure;

/**
 * Stage 3: the rolling average, the plain mean of the window's scores (0-100).
 */
class ComputeRollingAverage
{
    public function handle(PredictionContext $context, Closure $next): PredictionContext
    {
        $context->rollingAverage = $context->count() > 0 ? $context->scores()->avg() * 100 : null;

        return $next($context);
    }
}
