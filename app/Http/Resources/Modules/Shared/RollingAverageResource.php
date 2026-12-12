<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use Illuminate\Http\Request;

/**
 * A participant's rolling-average analysis (AttendanceAnalysisService, AnalysisContext::toArray) as the
 * pages get it (resources/js/utils/rollingAverage.js). The activities of the window are left out (the participant
 * analytics page gets them separately).
 */
class RollingAverageResource extends Resource
{
    /**
     * @param  array  $analysis  one item of AttendanceAnalysisService::analyzeMany
     */
    public function __construct(array $analysis)
    {
        parent::__construct($analysis);
    }

    public function toArray(Request $request): array
    {
        $analysis = $this->resource;

        return [
            'user_id' => $analysis['user']->id,
            'participant_name' => $analysis['participant_name'],
            'id_number' => $analysis['user']->id_number,
            'program' => $analysis['program']?->abbreviation,
            ...collect($analysis)->except(['user', 'program', 'participant_name', 'window', 'last_activity_at'])->all(),
        ];
    }
}
