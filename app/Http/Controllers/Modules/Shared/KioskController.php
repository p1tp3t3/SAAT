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
 * The attendance kiosk: a full screen for a display at the venue (the QR code of the day that applies now, a clock
 * and the day's check-ins). It opens without signing in, by its signed link (App\Support\KioskLink): staff get the
 * link from "Kiosks" on the activity page (ActivityKioskController), one per kiosk, each on one device; it cannot be guessed or made from the activity's own address, and
 * it closes with its activity (finished, cancelled or archived), not at a set time.
 */
class KioskController extends Controller
{
    use ManagesActivities;

    /**
     * The kiosk screen (signed link, no sign-in), on the device that started it. Any other device gets the start page: a button to
     * start it there, or that it is already in use. (Opening the link alone takes nothing: a chat app's link preview opens it too.)
     */
    public function show(Request $request, ActivitySchedule $activity, Kiosk $kiosk): Response
    {
        $this->belongs($activity, $kiosk);

        if (! $kiosk->runsOn($request->cookie($kiosk->cookieName()))) {
            return Inertia::render('Shared/Attendance/KioskStart', [
                'kiosk' => $kiosk->name,
                'activity' => $activity->title,
                'closed' => $activity->kiosksClosed(),
                'inUse' => $kiosk->device_hash !== null,
                'startUrl' => KioskLink::startUrl($kiosk),
            ]);
        }
        $kiosk->seen();

        return Inertia::render('Shared/Attendance/Kiosk', [
            'activity' => $this->withKioskCodes(ActivityResource::one($this->syncStatusBySchedule($activity)), $activity, $kiosk),
            'kiosk' => $kiosk->name,
            'feedUrl' => KioskLink::feedUrl($kiosk),
            'submitUrl' => KioskLink::submitUrl($kiosk),
            'locationUrl' => KioskLink::locationUrl($kiosk),
            // its public broadcast channel (a secret name): the feed refreshes as soon as someone checks in
            'channel' => KioskLink::channel($activity),
        ]);
    }

    /** Starts the kiosk on this device (its cookie), unless another device has it: then the kiosk's link says so. */
    public function start(ActivitySchedule $activity, Kiosk $kiosk): RedirectResponse
    {
        $this->belongs($activity, $kiosk);

        $redirect = redirect()->away(KioskLink::url($kiosk));
        $token = $activity->kiosksClosed() ? null : $kiosk->start();

        return $token ? $redirect->withCookie(cookie()->forever($kiosk->cookieName(), $token)) : $redirect;
    }

    /** The activity with this kiosk's own QR codes in place of the days'. */
    private function withKioskCodes(array $data, ActivitySchedule $activity, Kiosk $kiosk): array
    {
        $code = fn (?ActivityDay $day) => $day ? $kiosk->codeFor($day) : null;

        return [
            ...$data,
            'qr_code' => $code($activity->placeDay()),
            'schedule' => collect($data['schedule'])->map(fn (array $day) => [...$day, 'qr_code' => $code($activity->dayOfSlot($day['slot']))])->all(),
        ];
    }

    private function belongs(ActivitySchedule $activity, Kiosk $kiosk): void
    {
        abort_unless((int) $kiosk->activity_schedule_id === (int) $activity->id, 404);
    }

    /** The kiosk's live feed: the latest check-ins, their photos by signed links too. 409: it no longer runs on this device. */
    public function feed(Request $request, ActivitySchedule $activity, Kiosk $kiosk): JsonResponse
    {
        $this->belongs($activity, $kiosk);
        if (! $kiosk->runsOn($request->cookie($kiosk->cookieName()))) {
            return response()->json(['message' => "{$kiosk->name} was disconnected from this device."], 409);
        }
        $kiosk->seen();
        $kiosk->renewCodes();

        // a closed kiosk does not show the students any more
        $attendances = $activity->kiosksClosed() ? collect() : Attendance::query()
            ->where('activity_schedule_id', $activity->id)
            ->with(['user:id,email', ...Attendance::KIOSKS])
            ->latest('check_in_time')
            ->latest('id')
            ->limit(15)
            ->get();

        return response()->json([
            // its QR codes: new ones after a student submitted with the one it showed
            'codes' => $kiosk->codes(),
            'attendances' => collect(AttendanceLogResource::many($attendances))->map(fn (array $row, int $index) => [
                ...$row,
                'photo_url' => $row['photo_url'] ? KioskLink::photoUrl($activity, $attendances[$index]) : null,
                'time_out_photo_url' => $row['time_out_photo_url'] ? KioskLink::photoUrl($activity, $attendances[$index], 'out') : null,
            ])->values(),
        ]);
    }

    /** Where its device is now, for the organizers' and the students' maps. 409: it no longer runs on this device. */
    public function locate(KioskLocationRequest $request, ActivitySchedule $activity, Kiosk $kiosk): JsonResponse
    {
        $this->belongs($activity, $kiosk);
        if (! $kiosk->runsOn($request->cookie($kiosk->cookieName()))) {
            return response()->json(['message' => "{$kiosk->name} was disconnected from this device."], 409);
        }
        // (once the activity is over it stays where it was)
        if (! $activity->kiosksClosed()) {
            $kiosk->update([...$request->safe(['latitude', 'longitude']), 'accuracy' => $request->validated('accuracy'), 'located_at' => now()]);
        }

        return response()->json(['success' => true]);
    }

    /**
     * A Time In / Time Out by ID number (a student without internet on their phone), saved as a request for an organizer to
     * approve. The same rules as a scan, at the time the student submitted it: the kiosk keeps it while it is offline and sends
     * it later. 422 / 409: refused for good; with any other answer the kiosk sends it again (the same client_id is saved once).
     */
    public function submit(KioskAttendanceRequest $request, ActivitySchedule $activity): JsonResponse
    {
        $sent = fn () => response()->json(['success' => true, 'message' => 'Attendance submitted. It will be recorded once the organizer approves it.']);
        $refuse = fn (string $message, int $status = 422) => response()->json(['message' => $message], $status);

        $idNumber = trim($request->validated('id_number'));
        $clientId = $request->validated('client_id');
        $at = now()->subSeconds((int) $request->validated('age_seconds'));

        $student = User::with('userProgram')->where('id_number', $idNumber)->where('activate', true)->first();
        if (! $student?->hasRole('Participant')) {
            return $refuse("No student has the ID number {$idNumber}. Check it and try again.");
        }

        // one at a time per student, so two sent together are not both saved
        return Cache::lock("attendance-request:{$activity->id}:{$student->id}", 30)->block(10, function () use ($request, $activity, $student, $clientId, $at, $sent, $refuse) {
            if (AttendanceRequest::where('client_id', $clientId)->exists()) {
                return $sent();
            }

            $day = $activity->dayOfSlot($request->validated('slot'));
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
                return $refuse('You are not a participant of this activity. It is for: '.$activity->audienceLabel($day).'.');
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
                ->pluck('mode');

            if ($mode === 'time-in' ? $attendance?->check_in_time : $attendance?->check_out_time) {
                return $refuse("Your {$record->modeLabel()} is already recorded.", 409);
            }
            if ($waiting->contains($mode)) {
                return $refuse("Your {$record->modeLabel()} was already submitted. It is waiting for the organizer.", 409);
            }
            if ($mode === 'time-out' && ! $attendance?->check_in_time && ! $waiting->contains('time-in')) {
                return $refuse('No Time In was found for you, so you cannot Time Out.');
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

            return $sent();
        });
    }

    /** A check-in photo on the kiosk (signed link). */
    public function photo(ActivitySchedule $activity, Attendance $attendance, string $type = 'in')
    {
        abort_unless((int) $attendance->activity_schedule_id === (int) $activity->id, 404);

        return $this->attendancePhoto($attendance, $type);
    }
}
