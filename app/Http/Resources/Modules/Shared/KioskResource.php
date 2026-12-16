<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Kiosk;
use App\Support\KioskLink;
use Illuminate\Http\Request;

/**
 * A kiosk in an activity's Kiosks dialog and QR Codes card (staff only: it has the kiosk's link and QR code).
 *
 * @mixin Kiosk
 */
class KioskResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->resource->status(),
            // for the day that applies now (it changes after each student who submits with it)
            'qr_code' => ! $this->activity->kiosksClosed() && ($day = $this->activity->placeDay()) ? $this->resource->codeFor($day) : null,
            'url' => KioskLink::url($this->resource),
        ];
    }
}
