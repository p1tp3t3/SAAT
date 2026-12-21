<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A reusable activity (with its organizer and activities loaded, each with its attendances_count), and its schedules summed up.
 *
 * @mixin Activity
 */
class ActivitySeriesResource extends Resource
{
    public function __construct(Activity $series)
    {
        parent::__construct($series);
    }

    public function toArray(Request $request): array
    {
        $shown = $this->shown();

        return [
            'id' => $this->resource->getRouteKey(),
            'activity_number' => $this->activity_number,
            'title' => $this->title,
            'organizer' => $this->organizer ? ['name' => $this->organizer->name] : null,
            'can_manage' => $request->user() !== null && $this->resource->canBeManagedBy($request->user()),
            'archived' => $this->resource->isArchived(),
            'archived_at' => Present::date($this->archived_at),
            'schedules_count' => $this->schedules->count(),
            // (the one who created it; an administrator's: the activity organizers)
            'attendances_count' => $request->user() && $this->resource->attendanceSeenBy($request->user()) ? (int) $this->schedules->sum('attendances_count') : null,
            'schedule' => $shown ? [
                'id' => $shown->getRouteKey(),
                'schedule_no' => $shown->schedule_no,
                'title' => $shown->schedule_title,
                'start_iso' => $shown->start_date?->toIso8601String(),
                'dates' => collect([$shown->start_date, $shown->end_date])->filter()->map(fn ($date) => Present::date($date))->unique()->implode(' – '),
                'status' => $shown->status,
            ] : null,
        ];
    }

    /** The schedule to show of it: the one running, else the next one, else the last one. */
    private function shown(): ?ActivitySchedule
    {
        $byStart = $this->schedules->sortBy('start_date')->values();

        return $byStart->firstWhere('status', 'active') ?? $byStart->firstWhere('status', 'pending') ?? $byStart->last();
    }
}
