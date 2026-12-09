<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Resource;
use App\Models\ActivitySchedule;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * An activity a user manages, on their details page: id, title and start day.
 *
 * @mixin ActivitySchedule
 */
class OrganizedActivityResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->getRouteKey(),
            'title' => $this->title,
            'start_day' => Present::date($this->start_date),
        ];
    }
}
