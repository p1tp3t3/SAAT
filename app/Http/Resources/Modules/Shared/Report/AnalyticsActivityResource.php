<?php

namespace App\Http\Resources\Modules\Shared\Report;

use App\Http\Resources\Resource;
use App\Models\ActivitySchedule;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * The activity at the top of its analytics page: title, when and where it is held, its status and organizer.
 *
 * @mixin ActivitySchedule
 */
class AnalyticsActivityResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->getRouteKey(),
            'title' => $this->title,
            'start' => Present::date($this->start_date, 'M d, Y h:i A'),
            'date_range' => $this->dateRange(),
            'days' => count($this->resource->dayDates()),
            'location' => $this->resource->hasSeveralPlaces() ? 'Different location each day' : ($this->location ?: null),
            'status' => $this->status,
            'organizer' => $this->organizer?->name,
            'program_scope' => $this->resource->audience()['scope'],
        ];
    }

    /** "Dec 03, 2026 · 8:00 AM – 5:00 PM", or "Dec 03 – Dec 05, 2026" for several days. */
    private function dateRange(): ?string
    {
        $start = $this->start_date;
        $end = $this->end_date;
        if (! $start || ! $end) {
            return null;
        }
        if ($start->isSameDay($end)) {
            return $start->format('M d, Y').' · '.$start->format('g:i A').' – '.$end->format('g:i A');
        }

        return $start->format($start->isSameYear($end) ? 'M d' : 'M d, Y').' – '.$end->format('M d, Y');
    }
}
