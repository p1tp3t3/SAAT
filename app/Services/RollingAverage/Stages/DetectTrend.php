<?php

namespace App\Services\RollingAverage\Stages;

use App\Services\RollingAverage\AnalysisContext;
use Closure;
use Illuminate\Support\Collection;

/**
 * Stage 4: the trend, the newer half of the window against the older half. More than `trend_threshold_points`
 * better is improving, worse is declining, else stable.
 */
class DetectTrend
{
    public function handle(AnalysisContext $context, Closure $next): AnalysisContext
    {
        $context->trend = self::of($context->scores());

        return $next($context);
    }

    /** The trend of scores (0-1, oldest first), or null without any (a program's rolling average uses it too). */
    public static function of(Collection $scores): ?string
    {
        if ($scores->isEmpty()) {
            return null;
        }
        if ($scores->count() < 2) {
            return 'stable';
        }

        $split = max(1, (int) floor($scores->count() / 2));
        $difference = ($scores->slice($split)->avg() - $scores->take($split)->avg()) * 100;
        $threshold = (float) config('attendance_analysis.trend_threshold_points', 5);

        return $difference > $threshold ? 'improving' : ($difference < -$threshold ? 'declining' : 'stable');
    }
}
