<?php

namespace App\Http\Resources\Modules\Participant;

use App\Http\Resources\Resource;
use App\Models\Kiosk;
use Illuminate\Http\Request;

/**
 * A kiosk on the students' map: only its code, its color and where it is (its link and QR code are the staff's: KioskResource).
 *
 * @mixin Kiosk
 */
class StandbyKioskResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->kiosk_code,
            'color' => $this->color,
            'status' => $this->resource->status(),
            'location' => $this->resource->location(),
        ];
    }
}
