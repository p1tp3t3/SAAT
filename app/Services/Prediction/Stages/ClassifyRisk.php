<?php

namespace App\Services\Prediction\Stages;

use App\Services\Prediction\PredictionContext;
use Closure;

/**
 * Stage 7: the risk (low >= risk_thresholds.low, moderate >= risk_thresholds.moderate, else high), how much to trust
 * it (a full window is high confidence), the current run of absences and a one-line reason.
 */
class ClassifyRisk
{
    public function handle(PredictionContext $context, Closure $next): PredictionContext
    {
        $count = $context->count();

        if ($context->prediction !== null) {
            $low = (float) config('attendance_prediction.risk_thresholds.low', 80);
            $moderate = (float) config('attendance_prediction.risk_thresholds.moderate', 60);
            $context->risk = $context->prediction >= $low ? 'low' : ($context->prediction >= $moderate ? 'moderate' : 'high');
        }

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
            ? 'Insufficient attendance data for prediction.'
            : ($count < $context->window ? 'Limited attendance history.' : "Based on the participant's last {$context->window} activities, weighted toward recent attendance.")
                .' Attendance trend is '.$context->trend.'.';

        return $next($context);
    }
}
