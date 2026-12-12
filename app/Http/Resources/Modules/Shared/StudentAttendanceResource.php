<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Enrollment;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A row of a students / participants list (Program Head and Activity Organizer): the student, their
 * attendance at the given activities (ProgramAttendanceService::studentStats) and their analysis.
 */
class StudentAttendanceResource extends Resource
{
    /**
     * @param  array  $stats  one item of ProgramAttendanceService::studentStatsWithAnalysis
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
            'id_number' => $user->id_number,
            'email' => $user->email,
            'avatar_url' => $user->avatarUrl(),
            'program' => $user->program?->abbreviation,
            'year_level' => Enrollment::yearLevelLabel($user->currentEnrollment?->year_level),
            'eligible' => $item['eligible'],
            'attended' => $item['attended'],
            'missed' => $item['missed'],
            'attendance_rate' => $item['attendance_rate'],
            'analysis' => RollingAverageResource::one($item['analysis']),
            'last_attended' => Present::date($item['last_attended']),
        ];
    }
}
