<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Attendance;
use App\Support\Present;
use App\Support\RouteKey;
use Illuminate\Http\Request;

/**
 * A row of an activity's attendance log (activity details page and its live updates): who, when,
 * the photos, distance and remarks. Load user, kiosk and kioskOut beforehand.
 *
 * @mixin Attendance
 */
class AttendanceLogResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->user?->name ?? 'Unknown participant',
            'id_number' => $this->user?->id_number,
            'email' => $this->user?->email ?? '—',
            'photo_url' => $this->face_photo
                ? route('admin.activities.attendance.photo', [RouteKey::encode((int) $this->activity_schedule_id, 'activity'), $this->id])
                : null,
            'time_out_photo_url' => $this->face_photo_out
                ? route('admin.activities.attendance.photo', [RouteKey::encode((int) $this->activity_schedule_id, 'activity'), $this->id, 'out'])
                : null,
            // the activity day the record is for (an activity of several days has one record per day)
            'day' => $this->attendance_date?->format('D, M d'),
            'date' => $this->attendance_date?->format('Y-m-d'),
            // the day's time slot (a schedule day's slot)
            'slot' => $this->slot(),
            'check_in_time' => Present::date($this->check_in_time, 'g:i A') ?? '—',
            'check_out_time' => Present::date($this->check_out_time, 'g:i A') ?? '—',
            'check_in_full' => Present::date($this->check_in_time, 'M d, Y g:i A') ?? '—',
            'check_out_full' => Present::date($this->check_out_time, 'M d, Y g:i A') ?? '—',
            'status' => $this->status ?? 'attended',
            'distance' => $this->distance_from_event !== null
                ? number_format((float) $this->distance_from_event, 1).' m'
                : '—',
            // where they checked in (the distance opens it on a map, with the day's check-in area)
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'accuracy' => $this->accuracy,
            // the kiosks it was taken at (Time In / Time Out), or null
            'kiosk' => $this->kiosk?->kiosk_number,
            'kiosk_out' => $this->kioskOut?->kiosk_number,
            'remarks' => $this->remarks ?? '—',
        ];
    }
}
