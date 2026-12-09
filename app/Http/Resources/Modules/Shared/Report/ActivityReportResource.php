<?php

namespace App\Http\Resources\Modules\Shared\Report;

use App\Http\Resources\Resource;
use App\Models\ActivitySchedule;
use Illuminate\Http\Request;

/**
 * One row of the filtered activities report (ActivityReportRequest): the activity and its performance
 * (the participants expected and those who attended, each counted once; the rate is of their check-ins on every day, from
 * AttendanceAnalyticsService::activityPerformance).
 *
 * @mixin ActivitySchedule
 */
class ActivityReportResource extends Resource
{
    /**
     * @param  array{expected?: int, present?: int, expected_participants?: int, attended_participants?: int, attendance_rate?: ?float}|null  $performance
     */
    public function __construct(ActivitySchedule $activity, private ?array $performance = null)
    {
        parent::__construct($activity);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->getRouteKey(),
            'reference_no' => $this->resource->fullReference(),
            'title' => $this->title,
            'organizer' => $this->organizer?->name ?? 'Unknown',
            'status' => ucfirst($this->status),
            'expected' => $this->performance['expected_participants'] ?? 0,
            'attendances_count' => $this->performance['attended_participants'] ?? 0,
            // what the rate is of, when there is one check-in for each of several days
            'check_ins' => ($this->performance['attendance_rate'] ?? null) !== null && $this->performance['expected'] !== $this->performance['expected_participants']
                ? "{$this->performance['present']} of {$this->performance['expected']} check-ins"
                : null,
            'attendance_rate' => $this->performance['attendance_rate'] ?? null,
        ];
    }
}
