<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Shared\AttendanceLogResource;
use App\Http\Resources\Modules\Shared\KioskLogActivityResource;
use App\Http\Resources\Modules\Shared\KioskResource;
use App\Http\Resources\Modules\Student\StandbyKioskResource;
use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Kiosk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kiosk Management: the signed-in organizer's own kiosks, used at all of their activities. Adding one, its link, disconnecting its
 * device (another one can then start it) and deleting one that took no attendance. Administrators only view the organizers' kiosks
 * and disconnect them (no adding, deleting or link). The kiosk's own screen: KioskController.
 */
class KioskManagementController extends Controller
{
    use ManagesActivities;

    private const LIMIT = 20;

    public function index(Request $request): Response
    {
        $today = Kiosk::activitiesOf($request->user()->id)->filter(fn (ActivitySchedule $activity) => $activity->isHeldToday())->values();
        $place = $today->first()?->placeDay();

        return Inertia::render('Shared/Kiosks/Index', [
            // the newest first (an activity organizer's include the administrators')
            'kiosks' => KioskResource::many(Kiosk::openTo($request->user())->with('organizer.roles')->latest('id')->get()),
            // the activities they show today, and where the first one is held (its check-in area, on the map)
            'today' => $today->pluck('title')->all(),
            'seesAttendance' => $request->user()->seesAttendance(),
            'place' => $place ? ['latitude' => $place->latitude, 'longitude' => $place->longitude, 'geofence_radius' => $place->radius()] : null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_if($request->user()->hasRole('Administrator'), 403, 'Administrators cannot add kiosks.');
        if (Kiosk::where('organizer_id', $request->user()->id)->count() >= self::LIMIT) {
            return response()->json(['message' => 'You can have at most '.self::LIMIT.' kiosks.'], 422);
        }

        $kiosk = Kiosk::create(['organizer_id' => $request->user()->id]);

        return response()->json(['message' => "{$kiosk->name} added.", 'kiosk' => KioskResource::one($kiosk)], 201);
    }

    public function disconnect(Kiosk $kiosk): JsonResponse
    {
        abort_unless(Kiosk::openTo(auth()->user())->whereKey($kiosk->id)->exists(), 403, 'You can only manage your own kiosks.');
        $kiosk->disconnect();

        return response()->json(['message' => "{$kiosk->name} was disconnected. Another device can now start it."]);
    }

    public function destroy(Kiosk $kiosk): JsonResponse
    {
        $this->authorizeKiosk($kiosk);
        if ($kiosk->hasRecords()) {
            return response()->json(['message' => "{$kiosk->name} has attendance, so it cannot be deleted."], 422);
        }
        $kiosk->delete();

        return response()->json(['message' => "{$kiosk->name} deleted."]);
    }

    /**
     * A kiosk's attendance log, for one activity: those it took attendance for or takes it for now (the dropdown, newest first), and the
     * attendance taken at it for the chosen one (?activity=, else the one held today, else the newest).
     */
    public function attendance(Request $request, Kiosk $kiosk): JsonResponse
    {
        abort_unless($request->user()->seesAttendance() && Kiosk::openTo($request->user())->whereKey($kiosk->id)->exists(), 403, 'You cannot see the attendance at this kiosk.');

        $activities = ActivitySchedule::query()
            ->whereIn('id', ActivityDay::query()->withoutEagerLoads()->whereIn('id', Attendance::where('kiosk_id', $kiosk->id)->select('activity_day_id'))->distinct()->pluck('activity_schedule_id')->merge($kiosk->activities()->modelKeys()))
            // the activities whose attendance they see (their own; an administrator's for activity organizers)
            ->whereHas('series', fn ($series) => $series->attendanceSeenBy($request->user()))
            ->orderByStart('desc')
            ->get();
        $chosen = $activities->first(fn (ActivitySchedule $activity) => $activity->getRouteKey() === $request->query('activity'))
            ?? $activities->first(fn (ActivitySchedule $activity) => $activity->isHeldToday())
            ?? $activities->first();

        return response()->json([
            'activities' => KioskLogActivityResource::many($activities),
            'activity' => $chosen?->getRouteKey(),
            'logs' => AttendanceLogResource::many($chosen
                ? Attendance::where('kiosk_id', $kiosk->id)->forActivity($chosen)->with(['user', Attendance::KIOSK])->latestTimeIn()->get()
                : collect()),
        ]);
    }

    /** The kiosks of an activity's organizer, for its map (where they are: on its days only, and for organizers) and its attendance log. */
    public function activity(Request $request, ActivitySchedule $activity): JsonResponse
    {
        $this->authorizeActivityView($activity);
        $located = $activity->isHeldToday() && $request->user()->organizesActivities();
        $day = $activity->placeDay();

        return response()->json([
            'kiosks' => collect(StandbyKioskResource::many($activity->kiosks()->get()))
                ->map(fn (array $kiosk) => $located && $day->servedBy($kiosk['id']) ? $kiosk : [...$kiosk, 'location' => null]),
            // the day (time slot) they are at: the one that applies now, else the first
            'slot' => $day?->slot(),
        ]);
    }

    private function authorizeKiosk(Kiosk $kiosk): void
    {
        abort_unless((int) $kiosk->organizer_id === (int) auth()->id() && ! auth()->user()->hasRole('Administrator'), 403, 'You can only manage your own kiosks.');
    }
}
