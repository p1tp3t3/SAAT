<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Resource;
use App\Models\ActivitySchedule;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * An activity open to a program (the program's view): title, organizer, first day, status, and whether it is
 * limited to chosen programs or open to all (load organizer beforehand).
 *
 * @mixin ActivitySchedule
 */
class ProgramActivityResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getRouteKey(),
            'title' => $this->title,
            'organizer' => $this->organizer?->name,
            'start_day' => Present::date($this->start_date),
            'start_time' => $this->start_date?->format('g:i A'),
            'status' => $this->status,
            'scope' => match (true) {
                $this->resource->hasSeparateAudiences() => 'Different each day',
                $this->program_scope === 'specific' => 'Selected programs',
                default => 'All programs',
            },
        ];
    }
}
