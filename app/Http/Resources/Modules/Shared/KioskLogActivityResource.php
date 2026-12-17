<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\ActivitySchedule;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * An activity in the dropdown of a kiosk's attendance log (Kiosk Management).
 *
 * @mixin ActivitySchedule
 */
class KioskLogActivityResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getRouteKey(),
            'title' => $this->title,
            'date' => Present::date($this->resource->days()->first()?->date, 'M d, Y'),
        ];
    }
}
