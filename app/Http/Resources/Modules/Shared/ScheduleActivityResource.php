<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * An activity on the conflict-aware schedule calendar: title, start, end and status.
 *
 * @mixin Activity
 */
class ScheduleActivityResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->getRouteKey(),
            'title' => $this->title,
            'start' => Present::date($this->start_date, 'Y-m-d\TH:i'),
            'end' => Present::date($this->end_date, 'Y-m-d\TH:i'),
            'status' => $this->status,
        ];
    }

    /** One day of the activity, as a calendar entry. */
    public static function day(Activity $activity, ActivitySchedule $day): array
    {
        return [
            'id' => $activity->getRouteKey(),
            'title' => $activity->title,
            'start' => Present::date($day->starts_at, 'Y-m-d\TH:i'),
            'end' => Present::date($day->ends_at, 'Y-m-d\TH:i'),
            'date' => $day->dateString(),
            'status' => $day->status,
            // who it is for: its programs (empty: every program) and year levels (empty: every year level)
            'program_ids' => $activity->programIds(),
            'year_levels' => $activity->yearLevels(),
        ];
    }
}
