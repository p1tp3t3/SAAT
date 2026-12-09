<?php

namespace App\Services\RollingAverage\Stages;

use App\Services\RollingAverage\AnalysisContext;
use Closure;

/**
 * Stage 3: the rolling average, the plain mean of the window's scores (0-100):
 * (x1 + x2 + ... + xn) / n.
 */
class ComputeRollingAverage
{
    public function handle(AnalysisContext $context, Closure $next): AnalysisContext
    {
        $context->rollingAverage = $context->count() > 0 ? $context->scores()->avg() * 100 : null;

        return $next($context);
    }
}
