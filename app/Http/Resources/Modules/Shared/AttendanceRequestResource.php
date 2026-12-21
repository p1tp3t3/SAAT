<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\AttendanceRequest;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A row of the Attendance Requests page. Load user.latestEnrollment.program, activity, kiosk and reviewer beforehand.
 *
 * @mixin AttendanceRequest
 */
class AttendanceRequestResource extends Resource
{
    public function toArray(Request $request): array
    {
        $day = $this->resource->day();

        return [
            'id' => $this->id,
            'name' => $this->user?->name ?? 'Unknown student',
            'id_number' => $this->user?->id_number,
            'program' => $this->user?->latestEnrollment?->program?->abbreviation,
            'activity' => $this->activity?->title,
            'day' => ($day ? $this->activity->dayLabel($day) : null) ?? $this->attendance_date->format('M d, Y'),
            'kiosk' => $this->kiosk?->kiosk_code,
            'mode' => $this->resource->modeLabel(),
            'submitted_at' => Present::date($this->submitted_at, 'M d, Y g:i A'),
            'submitted_order' => $this->submitted_at->timestamp,
            // only when the kiosk was offline: it got here later
            'received_at' => $this->submitted_at->diffInMinutes($this->created_at) >= 2 ? Present::date($this->created_at, 'M d, g:i A') : null,
            'photo_url' => route('admin.attendance-requests.photo', $this->id),
            'status' => $this->status,
            'reason' => $this->reason,
            'reviewed_by' => $this->reviewer?->name,
        ];
    }
}
