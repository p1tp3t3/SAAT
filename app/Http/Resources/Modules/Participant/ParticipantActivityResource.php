<?php

namespace App\Http\Resources\Modules\Participant;

use App\Http\Resources\Modules\Shared\ActivityResource;
use App\Models\ActivitySchedule;
use Illuminate\Http\Request;

/**
 * An activity as a student sees it: everything but its QR code. Students check in by scanning the QR shown at
 * the venue (the code comes with the scan), so the code itself is never sent to them.
 *
 * @mixin ActivitySchedule
 */
class ParticipantActivityResource extends ActivityResource
{
    public function toArray(Request $request): array
    {
        $activity = parent::toArray($request);
        unset($activity['qr_code']);
        // nor any day's
        $activity['schedule'] = array_map(fn (array $day) => collect($day)->except('qr_code')->all(), $activity['schedule']);

        return $activity;
    }
}
