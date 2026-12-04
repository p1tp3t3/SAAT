<?php

namespace App\Http\Resources\Modules\Shared\Report;

use App\Http\Resources\Resource;
use App\Models\Attendance;
use App\Support\Present;
use App\Support\RouteKey;
use Illuminate\Http\Request;

/**
 * One row of the filtered attendance report (AttendanceReportRequest). Load activity and user.program beforehand.
 *
 * @mixin Attendance
 */
class AttendanceReportResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'activity_id' => RouteKey::encode((int) $this->activity_id, 'activity'),
            'activity' => $this->activity?->title ?? 'N/A',
            'participant' => $this->user?->name ?? 'Unknown',
            'program' => $this->user?->program?->abbreviation ?? '—',
            'has_photo' => (bool) $this->face_photo,
            'check_in' => Present::date($this->check_in_time, 'M d, Y H:i') ?? '—',
            'check_out' => Present::date($this->check_out_time, 'M d, Y H:i') ?? '—',
            'status' => $this->status ?? 'N/A',
            'distance' => $this->distance_from_event === null ? '—' : number_format($this->distance_from_event, 1).' m',
            'method' => $this->verification_method ?? '—',
        ];
    }
}
