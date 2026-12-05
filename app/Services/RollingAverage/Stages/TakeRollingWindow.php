<?php

namespace App\Services\RollingAverage\Stages;

use App\Services\RollingAverage\AnalysisContext;
use Closure;

/**
 * Stage 2: the rolling window, the participant's last `window` activities (config attendance_analysis.rolling_window).
 */
class TakeRollingWindow
{
    public function handle(AnalysisContext $context, Closure $next): AnalysisContext
    {
        $context->records = $context->history->take(-$context->window)->values();

        return $next($context);
    }
}
