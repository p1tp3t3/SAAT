<?php

namespace App\Http\Resources\Modules\Shared\Report;

use App\Http\Resources\Resource;
use App\Models\Attendance;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * An attendance record on the analytics pages: who, Time In / Time Out, status and distance.
 * With $withActivity (a participant's history) it also names the activity and the day.
 * Load user.program, kiosk and kioskOut (and activity with $withActivity) beforehand.
 *
 * @mixin Attendance
 */
class AnalyticsAttendanceResource extends Resource
{
    public function __construct(Attendance $attendance, private bool $withActivity = false)
    {
        parent::__construct($attendance);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'participant' => $this->user?->name ?? 'Unknown',
            'id_number' => $this->user?->id_number,
            'program' => $this->user?->program?->abbreviation ?? '—',
            'time_in' => Present::date($this->check_in_time, 'g:i A') ?? '—',
            'time_out' => Present::date($this->check_out_time, 'g:i A') ?? '—',
            'status' => ucfirst($this->status ?? 'N/A'),
            'kiosk' => $this->kiosk?->kiosk_number,
            'kiosk_out' => $this->kioskOut?->kiosk_number,
            'distance' => $this->distance_from_event === null ? '—' : number_format($this->distance_from_event, 1).' m',
            ...($this->withActivity ? [
                'activity_id' => $this->activity_schedule_id,
                'activity_title' => $this->activity?->title ?? 'Unknown',
                'date' => Present::date($this->check_in_time) ?? '—',
                // for ordering a student's days of one activity
                'date_value' => Present::date($this->check_in_time, 'Y-m-d'),
            ] : []),
        ];
    }
}
