<?php

namespace App\Http\Resources\Modules\Shared\Report;

use App\Http\Resources\Resource;
use App\Models\Activity;
use Illuminate\Http\Request;

/**
 * One row of the filtered activities report (ActivityReportRequest): the activity, its check-ins
 * (attendances_count) and its performance (expected participants and attendance rate, from
 * AttendanceAnalyticsService::activityPerformance).
 *
 * @mixin Activity
 */
class ActivityReportResource extends Resource
{
    /**
     * @param  array{expected?: int, attendance_rate?: ?float}|null  $performance
     */
    public function __construct(Activity $activity, private ?array $performance = null)
    {
        parent::__construct($activity);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->getRouteKey(),
            'title' => $this->title,
            'organizer' => $this->organizer?->name ?? 'Unknown',
            'status' => ucfirst($this->status),
            'expected' => $this->performance['expected'] ?? 0,
            'attendances_count' => $this->attendances_count,
            'attendance_rate' => $this->performance['attendance_rate'] ?? null,
        ];
    }
}
