<?php

namespace App\Services\Prediction\Stages;

use App\Services\Prediction\PredictionContext;
use Closure;

/**
 * Stage 4: the weighted rolling average (0-100). Recent activities weigh more: weights 1, 2, ... n, oldest to newest.
 */
class ComputeWeightedAverage
{
    public function handle(PredictionContext $context, Closure $next): PredictionContext
    {
        $scores = $context->scores();

        if ($scores->isNotEmpty()) {
            $weights = $scores->keys()->map(fn (int $index) => $index + 1);
            $context->weightedAverage = $scores->zip($weights)->sum(fn ($pair) => $pair[0] * $pair[1]) / $weights->sum() * 100;
        }

        return $next($context);
    }
}
