<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * An activity on the conflict-aware schedule calendar: title, start, end and status.
 *
 * @mixin ActivitySchedule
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
    public static function day(ActivitySchedule $activity, ActivityDay $day): array
    {
        $audience = $activity->audienceOf($day);

        return [
            'id' => $activity->getRouteKey(),
            'title' => $activity->title,
            'schedule_title' => $activity->schedule_title,
            'start' => Present::date($day->starts_at, 'Y-m-d\TH:i'),
            'end' => Present::date($day->ends_at, 'Y-m-d\TH:i'),
            'date' => $day->dateString(),
            'status' => $day->status,
            // who that day is for: its programs (empty: every program) and year levels (empty: every year level)
            'program_ids' => $audience['program_ids'],
            'year_levels' => $audience['year_levels'],
            // and its sections ([id, program_id, year_level, name]; none: all students of its programs and year levels)
            'sections' => $audience['sections'],
            // the same in words, on the calendar (utils/format.js targetLabel)
            'program_scope' => $audience['scope'],
            'programs' => $audience['scope'] === 'specific'
                ? ($day->hasOwnAudience() ? $day->programs : $activity->programs)->map(fn ($program) => ['abbreviation' => $program->abbreviation])->values()->all()
                : [],
        ];
    }
}
