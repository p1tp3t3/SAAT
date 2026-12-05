<?php

namespace App\Http\Resources\Modules\ProgramHead;

use App\Http\Resources\Resource;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * An activity with how the Program Head's students attended it (ProgramAttendanceService::activityStats):
 * expected, present, absent and the attendance rate. Load the activity's organizer beforehand.
 */
class ActivityAttendanceResource extends Resource
{
    /**
     * @param  array  $stats  one item of ProgramAttendanceService::activityStats
     */
    public function __construct(array $stats)
    {
        parent::__construct($stats);
    }

    public function toArray(Request $request): array
    {
        $item = $this->resource;
        $activity = $item['activity'];

        return [
            'id' => $activity->getRouteKey(),
            'title' => $activity->title,
            'location' => $activity->location,
            'status' => $activity->status,
            'organizer' => $activity->organizer?->name,
            'start_day' => Present::date($activity->start_date),
            'start_time' => Present::date($activity->start_date, 'g:i A'),
            'ended' => $item['ended'],
            'expected' => $item['expected'],
            'present' => $item['present'],
            'absent' => $item['absent'],
            'attendance_rate' => $item['attendance_rate'],
        ];
    }
}
