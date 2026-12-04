<?php

namespace App\Http\Resources\Modules\Participant;

use App\Http\Resources\Resource;
use App\Models\Attendance;
use App\Support\Present;
use App\Support\RouteKey;
use Illuminate\Http\Request;

/**
 * A row of the participant's attendance history: the activity, Time In, Time Out and status.
 * Load activity beforehand.
 *
 * @mixin Attendance
 */
class AttendanceHistoryResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'activity_id' => RouteKey::encode((int) $this->activity_id, 'activity'),
            'title' => $this->activity->title,
            // where the day of this record was held
            'location' => $this->activity->days()->first(fn ($day) => $day->dateString() === $this->dayDate())?->location ?? $this->activity->location,
            'status' => $this->status,
            'check_in_day' => Present::date($this->check_in_time),
            'check_in_time' => Present::date($this->check_in_time, 'h:i A'),
            'check_out_day' => Present::date($this->check_out_time),
            'check_out_time' => Present::date($this->check_out_time, 'h:i A'),
        ];
    }
}
