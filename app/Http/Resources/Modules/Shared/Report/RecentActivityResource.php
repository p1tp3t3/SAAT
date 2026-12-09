<?php

namespace App\Http\Resources\Modules\Shared\Report;

use App\Http\Resources\Resource;
use App\Models\ActivitySchedule;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * An activity in the reports summary's short lists: the recent ones (with their start) and the top ones
 * (with their attendances_count).
 *
 * @mixin ActivitySchedule
 */
class RecentActivityResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->getRouteKey(),
            'title' => $this->title.' - '.$this->schedule_title,
            ...(isset($this->attendances_count) ? ['attendances_count' => $this->attendances_count] : ['start' => Present::date($this->start_date, 'M d, Y H:i')]),
        ];
    }
}
