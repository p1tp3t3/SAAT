<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use Illuminate\Http\Request;

/**
 * A participant's rolling-average prediction (AttendancePredictionService, PredictionContext::toArray) as the
 * pages get it (resources/js/utils/predictions.js). The activities of the window are left out (the participant
 * analytics page gets them separately).
 */
class PredictionResource extends Resource
{
    /**
     * @param  array  $prediction  one item of AttendancePredictionService::analyzeMany
     */
    public function __construct(array $prediction)
    {
        parent::__construct($prediction);
    }

    public function toArray(Request $request): array
    {
        $prediction = $this->resource;

        return [
            'user_id' => $prediction['user']->id,
            'participant_name' => $prediction['participant_name'],
            'program' => $prediction['program']?->abbreviation,
            ...collect($prediction)->except(['user', 'program', 'participant_name', 'window', 'last_activity_at'])->all(),
        ];
    }
}
