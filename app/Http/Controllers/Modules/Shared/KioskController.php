<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Shared\KioskAttendanceRequest;
use App\Http\Requests\Modules\Shared\KioskLocationRequest;
use App\Http\Resources\Modules\Shared\ActivityResource;
use App\Http\Resources\Modules\Shared\AttendanceLogResource;
use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Kiosk;
use App\Models\User;
use App\Support\ActivityFiles;
use App\Support\ActivityLog;
use App\Support\KioskLink;
use App\Support\Notifications;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The attendance kiosk: a full screen for a display at the venue (the QR code of its organizer's activity that is on now, a clock
 * and the day's check-ins). It opens without signing in, by its signed link (App\Support\KioskLink), which its organizer gets from
 * Kiosk Management (KioskManagementController); each runs on one device. The link cannot be guessed and has no expiry time.
 */
class KioskController extends Controller
{
    use ManagesActivities;

    /**
     * The kiosk screen (signed link, no sign-in), on the device that started it. Any other device gets the start page: a button to
     * start it there, or that it is already in use. (Opening the link alone takes nothing: a chat app's link preview opens it too.)
     */
    public function show(Request $request, Kiosk $kiosk): Response
    {
        if (! $kiosk->runsOn($request->cookie($kiosk->cookieName()))) {
            return Inertia::render('Shared/Attendance/KioskStart', [
                'kiosk' => $kiosk->name,
                'organizer' => $kiosk->organizer->name,
                'inUse' => $kiosk->device_hash !== null,
                'startUrl' => KioskLink::startUrl($kiosk),
            ]);
        }
        $kiosk->seen();

        return Inertia::render('Shared/Attendance/Kiosk', [
            // its organizer's activities of today and the coming days: the screen shows the one that is on
            'activities' => $kiosk->activities()->map(fn (ActivitySchedule $activity) => $this->onKiosk($this->syncStatusBySchedule($activity), $kiosk))->all(),
            'kiosk' => $kiosk->name,
            'feedUrl' => KioskLink::feedUrl($kiosk),
            'locationUrl' => KioskLink::locationUrl($kiosk),
            // the public broadcast channel of their kiosks (a secret name): the feed refreshes as soon as someone checks in
            'channel' => KioskLink::channel((int) $kiosk->organizer_id),
        ]);
    }

    /**
     * Starts the kiosk on this device (its cookie), unless another device has it: then the kiosk's link says so. Both go to the
     * activity log (Kiosks), with the device's IP address and browser, and who is signed in on it, if anyone.
     */
    public function start(Request $request, Kiosk $kiosk): RedirectResponse
    {
        $redirect = redirect()->away(KioskLink::url($kiosk));
        $token = $kiosk->start();
        ActivityLog::record(
            $request->user(),
            'kiosks',
            $token ? 'kiosk.started' : 'kiosk.refused',
            $token ? "Started {$kiosk->name} ({$kiosk->organizer?->name}) on a device" : "A device could not start {$kiosk->name} ({$kiosk->organizer?->name}): it is in use on another device",
            $kiosk,
        );

        return $token ? $redirect->withCookie(cookie()->forever($kiosk->cookieName(), $token)) : $redirect;
    }

    /** An activity on the kiosk: with the kiosk's own QR codes in place of the days', and where its attendance by ID number is sent. */
    private function onKiosk(ActivitySchedule $activity, Kiosk $kiosk): array
    {
        $data = ActivityResource::one($activity);
        $code = fn (?ActivityDay $day) => $day ? $kiosk->codeFor($day) : null;

        return [
            ...$data,
            'qr_code' => $code($activity->placeDay()),
            // (the days it is assigned to)
            'schedule' => collect($data['schedule'])
                ->filter(fn (array $day) => $activity->dayOfSlot($day['slot'])->servedBy($kiosk->id))
                ->map(fn (array $day) => [...$day, 'qr_code' => $code($activity->dayOfSlot($day['slot']))])
                ->values()->all(),
            'submit_url' => KioskLink::submitUrl($kiosk, $activity),
        ];
    }

    /** The kiosk's live feed: the latest check-ins of today's activities, their photos by signed links too. 409: it no longer runs on this device. */
    public function feed(Request $request, Kiosk $kiosk): JsonResponse
    {
        if (! $kiosk->runsOn($request->cookie($kiosk->cookieName()))) {
            return response()->json(['message' => "{$kiosk->name} was disconnected from this device."], 409);
        }
        $kiosk->seen();
        $kiosk->renewCodes();

        return response()->json([
            // its QR codes: new ones after a student submitted with the one it showed
            'codes' => (object) $kiosk->codes(),
            'attendances' => $kiosk->activities()
                ->filter(fn (ActivitySchedule $activity) => $activity->isHeldToday())
                ->flatMap(fn (ActivitySchedule $activity) => $this->latestAttendance($activity))
                ->values(),
        ]);
    }

    /** An activity's latest check-ins, for the kiosk. */
    private function latestAttendance(ActivitySchedule $activity): array
    {
        $attendances = $activity->attendances()
            ->with(['user:id,email', Attendance::KIOSK])
            ->latest('check_in_time')
            ->latest('id')
            ->limit(15)
            ->get();

        return collect(AttendanceLogResource::many($attendances))->map(fn (array $row, int $index) => [
            ...$row,
            'activity_id' => $activity->getRouteKey(),
            'photo_url' => $row['photo_url'] ? KioskLink::photoUrl($activity, $attendances[$index]) : null,
            'time_out_photo_url' => $row['time_out_photo_url'] ? KioskLink::photoUrl($activity, $attendances[$index], 'out') : null,
        ])->all();
    }

    /** Where its device is now, for the organizers' and the students' maps. 409: it no longer runs on this device. */
    public function locate(KioskLocationRequest $request, Kiosk $kiosk): JsonResponse
    {
        if (! $kiosk->runsOn($request->cookie($kiosk->cookieName()))) {
            return response()->json(['message' => "{$kiosk->name} was disconnected from this device."], 409);
        }
        $kiosk->update([...$request->safe(['latitude', 'longitude']), 'accuracy' => $request->validated('accuracy'), 'located_at' => now()]);

        return response()->json(['success' => true]);
    }

    /**
     * A Time In / Time Out by ID number (a student without internet on their phone), saved as a request for an organizer to
     * approve. The same rules as a scan, at the time the student submitted it: the kiosk keeps it while it is offline and sends
     * it later. 422 / 409: refused for good; with any other answer the kiosk sends it again (the same client_id is saved once).
     */
    public function submit(KioskAttendanceRequest $request, ActivitySchedule $activity): JsonResponse
    {
        $sent = fn (?string $title = null) => response()->json(['success' => true, 'message' => 'Attendance '.($title ? "for {$title} " : '').'submitted. It will be recorded once the organizer approves it.']);
        $refuse = fn (string $message, int $status = 422) => response()->json(['message' => $message], $status);

        $idNumber = trim($request->validated('id_number'));
        $clientId = $request->validated('client_id');
        $at = now()->subSeconds((int) $request->validated('age_seconds'));

        $student = User::with('latestEnrollment')->where('id_number', $idNumber)->where('activate', true)->first();
        if (! $student?->hasRole('Participant')) {
            return $refuse("No student has the ID number {$idNumber}. Check it and try again.");
        }

        // one at a time per student, so two sent together are not both saved
        return Cache::lock("attendance-request:{$student->id}", 30)->block(10, function () use ($request, $activity, $student, $clientId, $at, $sent, $refuse) {
            if (AttendanceRequest::where('client_id', $clientId)->exists()) {
                return $sent();
            }

            // the student's own activity of the date, whichever of the day's the kiosk showed
            $shown = $activity->dayOfSlot($request->validated('slot'))?->setRelation('activity', $activity);
            $day = $shown?->forStudent($student, $at);
            $activity = $day?->activity ?? $activity;
            if ($day !== $shown && $refusal = $day->refusalAt($request->integer('kiosk'))) {
                return $refuse($refusal);
            }
            if ($activity->isArchived() || ! $day || $day->status === 'cancelled') {
                return $refuse('This activity is not taking attendance.');
            }
            if ($at->lt($day->opensAt())) {
                return $refuse('Time In is not yet available. Attendance opens at '.Present::date($day->opensAt(), 'M d, g:i A').'.');
            }
            if ($at->gt($day->closesAt())) {
                return $refuse('Attendance was only open on '.$day->date->format('M d, Y').'.');
            }
            if (! $activity->isEligibleFor($student) || ! $activity->isEligibleOn($student, $day)) {
                return $refuse('You are not a student of this activity. It is for: '.$activity->audienceLabel($day).'.');
            }

            $mode = $at->gte($day->ends_at) ? 'time-out' : 'time-in';
            if ($mode === 'time-in' && Attendance::timeInStatus($day, $at) === 'absent') {
                return $refuse('Time In closed at '.Present::date($day->timeInClosesAt(), 'g:i A').'. You are considered absent.');
            }

            // what the student already has for this day: recorded, or still waiting (a rejected one can be sent again)
            $record = new AttendanceRequest([
                'client_id' => $clientId,
                'activity_schedule_id' => $activity->id,
                'user_id' => $student->id,
                'kiosk_id' => $activity->kiosks->find($request->integer('kiosk'))?->id,
                'attendance_date' => $day->dateString(),
                'session' => $day->session,
                'mode' => $mode,
                'submitted_at' => $at,
            ]);
            $attendance = $record->attendance();
            $waiting = AttendanceRequest::query()
                ->where('activity_schedule_id', $activity->id)
                ->where('user_id', $student->id)
                ->whereDate('attendance_date', $day->dateString())
                ->where('session', $day->session)
                ->where('status', 'pending')
                ->pluck('kiosk_id', 'mode');

            if ($mode === 'time-in' ? $attendance?->check_in_time : $attendance?->check_out_time) {
                return $refuse("Your {$record->modeLabel()} is already recorded.", 409);
            }
            if ($waiting->has($mode)) {
                return $refuse("Your {$record->modeLabel()} was already submitted. It is waiting for the organizer.", 409);
            }
            if ($mode === 'time-out' && ! $attendance?->check_in_time && ! $waiting->has('time-in')) {
                return $refuse('No Time In was found for you, so you cannot Time Out.');
            }
            $timeInKiosk = $attendance?->check_in_time ? $attendance->kiosk_id : $waiting->get('time-in');
            if ($mode === 'time-out' && $day->servedBy($timeInKiosk) && $code = Attendance::otherKiosk($timeInKiosk, $record->kiosk_id)) {
                return $refuse("You timed in at kiosk {$code}. Time Out at that same kiosk.");
            }

            $photo = $request->file('face_photo')->store(ActivityFiles::logs($activity), 'local');
            if (! $photo) {
                return $refuse('The photo could not be stored. Please try again.', 500);
            }

            $first = ! AttendanceRequest::where('activity_schedule_id', $activity->id)->where('status', 'pending')->exists();
            $record->face_photo = basename($photo);
            $record->save();
            if ($first) {
                Notifications::attendanceRequested($activity);
            }

            return $sent($activity->title);
        });
    }

    /** A check-in photo on the kiosk (signed link). */
    public function photo(ActivitySchedule $activity, Attendance $attendance, string $type = 'in')
    {
        abort_unless((int) $attendance->activity_schedule_id === (int) $activity->id, 404);

        return $this->attendancePhoto($attendance, $type);
    }
}
