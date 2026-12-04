<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Enrollment;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A row of a students / participants list (Program Head and Activity Manager): the student, their
 * attendance at the given activities (ProgramAttendanceService::studentStats) and their prediction.
 */
class StudentAttendanceResource extends Resource
{
    /**
     * @param  array  $stats  one item of ProgramAttendanceService::studentStatsWithPredictions
     */
    public function __construct(array $stats)
    {
        parent::__construct($stats);
    }

    public function toArray(Request $request): array
    {
        $item = $this->resource;
        $user = $item['user'];

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'avatar_url' => $user->avatarUrl(),
            'program' => $user->program?->abbreviation,
            'year_level' => Enrollment::yearLevelLabel($user->currentEnrollment?->year_level),
            'eligible' => $item['eligible'],
            'attended' => $item['attended'],
            'missed' => $item['missed'],
            'attendance_rate' => $item['attendance_rate'],
            'prediction' => PredictionResource::one($item['prediction']),
            'last_attended' => Present::date($item['last_attended']),
        ];
    }
}
