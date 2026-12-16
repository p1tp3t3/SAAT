<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Kiosk;
use App\Support\KioskLink;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A kiosk in an activity's Kiosks and Map tabs (staff only: it has the kiosk's link). Its QR code is only on the kiosk's own screen.
 *
 * @mixin Kiosk
 */
class KioskResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->kiosk_code,
            'color' => $this->color,
            'name' => $this->name,
            'added_at' => Present::date($this->created_at, 'M d, Y g:i A'),
            'added_ago' => $this->created_at?->diffForHumans(),
            'status' => $this->resource->status(),
            'url' => KioskLink::url($this->resource),
            // where it is, on the map: for those who run activities, not the administrator
            'location' => $request->user()?->organizesActivities() ? $this->resource->location() : null,
        ];
    }
}
