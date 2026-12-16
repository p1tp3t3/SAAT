<?php

namespace App\Http\Resources\Modules\Shared\Report;

use App\Http\Resources\Resource;
use App\Models\Attendance;
use App\Support\Present;
use App\Support\RouteKey;
use Illuminate\Http\Request;

/**
 * One row of the filtered attendance report (AttendanceReportRequest). Load activity, user.program, kiosk and kioskOut beforehand.
 *
 * @mixin Attendance
 */
class AttendanceReportResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'activity_id' => RouteKey::encode((int) $this->activity_schedule_id, 'activity'),
            'activity' => $this->activity?->title ?? 'N/A',
            'participant' => $this->user?->name ?? 'Unknown',
            'id_number' => $this->user?->id_number,
            'program' => $this->user?->program?->abbreviation ?? '—',
            'has_photo' => (bool) $this->face_photo,
            'has_photo_out' => (bool) $this->face_photo_out,
            'check_in' => Present::date($this->check_in_time, 'M d, Y H:i') ?? '—',
            'check_out' => Present::date($this->check_out_time, 'M d, Y H:i') ?? '—',
            'kiosk' => $this->kiosk?->kiosk_number,
            'kiosk_out' => $this->kioskOut?->kiosk_number,
            'status' => $this->status ?? 'N/A',
        ];
    }
}
