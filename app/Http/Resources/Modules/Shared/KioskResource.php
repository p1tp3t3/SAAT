<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Kiosk;
use App\Support\KioskLink;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A kiosk in Kiosk Management (only for its organizer, and an administrator's also for the activity organizers: it has the kiosk's link). Its QR code is only on the kiosk's own screen.
 *
 * @mixin Kiosk
 */
class KioskResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            // the encrypted id, for its addresses (/kiosks/{key}/...)
            'key' => $this->getRouteKey(),
            'code' => $this->kiosk_code,
            'color' => $this->color,
            'name' => $this->name,
            'added_at' => Present::date($this->created_at, 'M d, Y g:i A'),
            'added_ago' => $this->created_at?->diffForHumans(),
            // the activities it takes attendance for today
            'today' => implode(', ', $this->resource->today()),
            'status' => $this->resource->status(),
            // not for administrators (they only view kiosks)
            'url' => $request->user()?->hasRole('Administrator') ? null : KioskLink::url($this->resource),
            'last_seen' => $this->last_seen_at?->diffForHumans(),
            // where it is, on the map
            'location' => $this->resource->location(),
            // false: an administrator's open to the activity organizers, or an organizer's open to the administrators (they cannot delete it)
            'own' => $own = (int) $this->organizer_id === (int) $request->user()?->id,
            // who handles it: "You", or the owner's name, and their role
            'handled_by' => $own ? 'You' : $this->organizer?->name,
            'handled_by_role' => $this->organizer?->roles->first()?->name,
            // one with attendance is kept
            'has_records' => $this->resource->hasRecords(),
        ];
    }
}
