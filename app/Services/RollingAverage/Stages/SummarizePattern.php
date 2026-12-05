<?php

namespace App\Services\RollingAverage\Stages;

use App\Services\RollingAverage\AnalysisContext;
use Closure;

/**
 * Stage 6: how much to trust the averages (a full window is high confidence), the current run of absences and a
 * one-line reason.
 */
class SummarizePattern
{
    public function handle(AnalysisContext $context, Closure $next): AnalysisContext
    {
        $count = $context->count();

        $context->confidence = $count >= $context->window ? 'high' : ($count >= max(3, (int) ceil($context->window * 0.6)) ? 'moderate' : 'low');

        $run = 0;
        foreach ($context->records->reverse() as $record) {
            if ($record['status'] !== 'absent') {
                break;
            }
            $run++;
        }
        $context->consecutiveAbsences = $run;

        $context->reason = $count === 0
            ? 'Insufficient attendance data for the rolling average.'
            : ($count < $context->window ? 'Limited attendance history.' : "Based on the participant's last {$context->window} activities, weighted toward recent attendance.")
                .' Attendance trend is '.$context->trend.'.';

        return $next($context);
    }
}
