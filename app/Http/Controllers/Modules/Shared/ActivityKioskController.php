<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Shared\KioskResource;
use App\Models\ActivitySchedule;
use App\Models\Kiosk;
use Illuminate\Http\JsonResponse;

/**
 * An activity's kiosks, for the staff who can see it (the Kiosks tab of the activity page): adding one, disconnecting
 * its device (so another one can start it) and deleting one. Once the
 * activity is over (ActivitySchedule::kiosksClosed) they are only shown, with its status. The kiosk's own screen: KioskController.
 */
class ActivityKioskController extends Controller
{
    use ManagesActivities;

    private const LIMIT = 20;

    public function index(ActivitySchedule $activity): JsonResponse
    {
        $this->authorizeActivityView($activity);

        return response()->json([
            // the newest first
            'kiosks' => KioskResource::many($activity->kiosks()->reorder('id', 'desc')->get()->each->setRelation('activity', $activity)),
            'closed' => $activity->kiosksClosed(),
            // the day (time slot) their QR codes are for: the one that applies now, else the first
            'slot' => $activity->placeDay()?->slot(),
        ]);
    }

    public function store(ActivitySchedule $activity): JsonResponse
    {
        $this->authorizeActivityView($activity);
        $this->refuseWhenClosed($activity);

        if ($activity->kiosks()->count() >= self::LIMIT) {
            return response()->json(['message' => 'An activity can have at most '.self::LIMIT.' kiosks.'], 422);
        }

        $kiosk = $activity->kiosks()->create();

        return response()->json(['message' => "{$kiosk->name} added.", 'kiosk' => KioskResource::one($kiosk)], 201);
    }

    public function disconnect(ActivitySchedule $activity, Kiosk $kiosk): JsonResponse
    {
        $this->authorizeKiosk($activity, $kiosk);
        $this->refuseWhenClosed($activity);

        $kiosk->disconnect();

        return response()->json(['message' => "{$kiosk->name} was disconnected. Another device can now start it."]);
    }

    public function destroy(ActivitySchedule $activity, Kiosk $kiosk): JsonResponse
    {
        $this->authorizeKiosk($activity, $kiosk);

        $this->refuseWhenClosed($activity);

        if ($kiosk->hasRecords()) {
            return response()->json(['message' => "{$kiosk->name} has attendance, so it cannot be deleted."], 422);
        }
        $kiosk->delete();

        return response()->json(['message' => "{$kiosk->name} deleted."]);
    }

    private function refuseWhenClosed(ActivitySchedule $activity): void
    {
        abort_if($activity->kiosksClosed(), 422, 'The activity is over, so its kiosks can no longer be changed.');
    }

    private function authorizeKiosk(ActivitySchedule $activity, Kiosk $kiosk): void
    {
        $this->authorizeActivityView($activity);
        abort_unless((int) $kiosk->activity_schedule_id === (int) $activity->id, 404);
    }
}
