<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Shared\ScanAttendanceRequest;
use App\Http\Resources\Modules\Shared\AttendanceLogResource;
use App\Http\Resources\Modules\Shared\ParticipantCardResource;
use App\Jobs\ProcessQRAttendanceJob;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\User;
use App\Services\GeofenceService;
use App\Support\ActivityFiles;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class AttendanceController extends Controller
{
    use ManagesActivities;

    public function __construct(protected GeofenceService $geofenceService) {}

    /**
     * Live feed for the attendance log on the activity details page (the kiosk has its own: KioskController).
     */
    public function updates(ActivitySchedule $activity): JsonResponse
    {
        $this->authorizeActivityView($activity);
        // the one who created the activity (an administrator's: the activity organizers)
        abort_unless((bool) $activity->series?->attendanceSeenBy(request()->user()), 403);

        $attendances = Attendance::query()
            ->where('activity_schedule_id', $activity->id)
            ->with(['user:id,email', Attendance::KIOSK])
            ->latest('check_in_time')
            ->latest('id')
            ->limit(15)
            ->get();

        return response()->json([
            'attendances' => AttendanceLogResource::many($attendances),
            'count' => Attendance::where('activity_schedule_id', $activity->id)->count(),
        ]);
    }

    public function photo(ActivitySchedule $activity, Attendance $attendance, string $type = 'in')
    {
        $this->authorizeActivityView($activity);
        // the one who created the activity (an administrator's: the activity organizers)
        abort_unless((bool) $activity->series?->attendanceSeenBy(request()->user()), 403);
        abort_unless((int) $attendance->activity_schedule_id === (int) $activity->id, 404);

        return $this->attendancePhoto($attendance, $type);
    }

    /**
     * Record a Time In (until 15 minutes after the start) or Time Out (after the activity ends). Always answers JSON.
     */
    public function scan(ScanAttendanceRequest $request, ActivitySchedule $activity): JsonResponse
    {
        // at a kiosk: the student's own activity, whichever of the day's the kiosk showed
        $activity = $request->activity();

        if ($activity->isArchived()) {
            return response()->json(['message' => 'This activity is archived and no longer takes attendance.'], 422);
        }

        $activity = $this->syncStatusBySchedule($activity);
        $authenticatedUser = $request->user();
        $now = now()->timezone(config('app.timezone'));
        $userId = (int) $authenticatedUser->id;

        if ($request->filled('user_id') && (int) $request->input('user_id') !== $userId) {
            if (! $authenticatedUser->hasRole(['Administrator', 'Activity Organizer'])) {
                return response()->json(['message' => 'You are not authorized to mark attendance for this user.'], 403);
            }

            if ($authenticatedUser->hasRole('Administrator')) {
                $userId = (int) $request->input('user_id');
            }
        }

        // Students check in only by scanning the activity's QR code (the code comes with the scan);
        // administrators may still mark attendance by hand.
        $needsQr = $request->input('source') === 'qr' || ! $authenticatedUser->hasRole('Administrator');
        if ($needsQr && ! $request->filled('qr_code')) {
            return response()->json(['message' => "Scan the activity's QR code to check in."], 422);
        }
        // each day has its own QR code: the day the scanned code belongs to
        $scannedDay = $needsQr ? $request->scannedDay() : null;
        if ($needsQr && ! $scannedDay) {
            return response()->json(['message' => 'This QR code is no longer valid. Scan the QR code shown at the venue now.'], 422);
        }

        // the kiosk whose QR code was scanned (none: the activity's own code)
        $kiosk = $needsQr ? $request->kiosk() : null;

        $attendanceUser = User::with('latestEnrollment')->find($userId);

        if (! $attendanceUser || ! $activity->isEligibleFor($attendanceUser)) {
            return response()->json(['message' => 'You are not eligible for this activity because your program is not included.'], 403);
        }

        // attendance is per day: the day this check-in is for, within its hours (checked by ScanAttendanceRequest)
        $day = $request->attendanceDay();
        $dayLabel = $activity->dayLabel($day);
        $attendanceDate = $day->dateString();

        // a day's QR code only checks students in on that day
        if ($scannedDay && $scannedDay->slot() !== $day->slot()) {
            return response()->json([
                'message' => 'This QR code is for '.($activity->dayLabel($scannedDay) ?? 'another day').'. Scan the QR code of '.($dayLabel ?? 'today').'.',
            ], 422);
        }
        // the day can have its own participants
        if (! $activity->isEligibleOn($attendanceUser, $day)) {
            return response()->json([
                'message' => 'You are not a student on '.($dayLabel ?? 'this day').'. It is for: '.$activity->audienceLabel($day).'.',
            ], 403);
        }
        $activityEnd = $day->ends_at->copy()->timezone(config('app.timezone'));

        $attendance = Attendance::where('activity_schedule_id', $activity->id)
            ->where('user_id', $userId)
            ->whereDate('attendance_date', $attendanceDate)
            ->where('session', $day->session)
            ->first();

        $isTimeOutPhase = $activityEnd && $now->gte($activityEnd);
        $mode = $isTimeOutPhase ? 'time-out' : 'time-in';

        if ($mode === 'time-in' && $attendance && ! empty($attendance->check_in_time)) {
            return response()->json([
                'success' => false,
                'mode' => 'time-in',
                'status' => $attendance->status,
                'message' => $dayLabel
                    ? "You have already marked your attendance for {$dayLabel}."
                    : 'You have already marked your attendance for this activity.',
                'remark' => $attendance->remarks ?? 'Checked in already.',
            ], 409);
        }

        // a cancelled day takes no attendance
        if ($mode === 'time-in' && $day->status === 'cancelled') {
            return response()->json(['message' => 'Attendance is not currently available for this activity.'], 422);
        }

        // from the start they are late; 15 minutes after it Time In is closed, and they are absent (no record)
        if ($mode === 'time-in' && Attendance::timeInStatus($day, $now) === 'absent') {
            return response()->json([
                'message' => 'Time In is closed. You are considered absent.',
                'action_message' => 'Time In'.($dayLabel ? " for {$dayLabel}" : '').' closed at '.$day->timeInClosesAt()->timezone(config('app.timezone'))->format('g:i A')
                    .', '.Attendance::LATE_MINUTES.' minutes after the start. You are considered absent.',
            ], 422);
        }

        // The location is always verified, against the day's own place (each day can be held somewhere else);
        // not when an administrator marks someone else's attendance by hand (there is no location of theirs).
        $geofenceResult = null;
        $checksLocation = $userId === (int) $authenticatedUser->id;

        if ($checksLocation && ! $day->hasPin()) {
            return response()->json(['message' => 'This activity geofence is not configured correctly. Please contact the activity organizer.'], 422);
        }

        if ($checksLocation) {
            if (! $request->filled('latitude') || ! $request->filled('longitude') || ! $request->filled('accuracy')) {
                return response()->json(['message' => 'Location data is required to mark attendance.'], 422);
            }

            $accuracy = (float) $request->input('accuracy');
            if (! is_finite($accuracy)) {
                return response()->json(['message' => 'Your location accuracy is too low. Please enable location services and try again.'], 422);
            }

            $participantLatitude = (float) $request->input('latitude');
            $participantLongitude = (float) $request->input('longitude');
            $radius = (float) $day->radius();

            $geofenceResult = $this->geofenceService->check(
                (float) $day->latitude,
                (float) $day->longitude,
                $participantLatitude,
                $participantLongitude,
                $radius,
                $accuracy
            );

            Log::info('Attendance geofence verification', [
                'activity_schedule_id' => $activity->id,
                'participant_accuracy' => $accuracy,
                'configured_radius' => $radius,
                'distance' => $geofenceResult['distance'],
                'effective_radius' => $geofenceResult['effective_radius'],
                'verification_status' => $geofenceResult['verification_status'],
                'inside' => $geofenceResult['inside'],
            ]);

            // A reading that places them inside the area counts however rough; a rough one outside it is refused as
            // too imprecise to decide (resources/js/utils/geo.js locationVerdict)
            $placedInside = $geofenceResult['distance'] <= $radius;
            if ($accuracy > (float) config('geofence.max_accuracy_meters', 100) && ! $placedInside) {
                return response()->json(['message' => 'Your location accuracy is too low to confirm you are at the activity. Move to an area with a clearer signal and try again.'], 422);
            }

            if (! $geofenceResult['inside']) {
                $distance = $geofenceResult['distance'];

                return response()->json([
                    'message' => 'You are outside the attendance area. Please move closer to the activity location and try again.',
                    'distance_message' => "You are approximately {$distance} meters away from the activity venue. Attendance can only be marked within the allowed area.",
                    'distance' => $distance,
                    'accuracy' => $accuracy,
                ], 422);
            }
        }

        if ($isTimeOutPhase && (! $attendance || empty($attendance->check_in_time))) {
            return response()->json([
                'message' => 'Attendance is not currently available for this activity.',
                'action_message' => $dayLabel
                    ? "{$dayLabel} has already ended and no Time In record was found for it."
                    : 'The activity has already ended and no Time In record was found.',
            ], 422);
        }

        if ($mode === 'time-out' && ! empty($attendance?->check_out_time)) {
            return response()->json(['message' => $dayLabel
                ? "You have already marked your Time Out for {$dayLabel}."
                : 'You have already marked your Time Out for this activity.'], 409);
        }

        // (an administrator who marks it by hand scans no kiosk)
        if ($mode === 'time-out' && $needsQr && $day->servedBy($attendance->kiosk_id) && $code = Attendance::otherKiosk($attendance->kiosk_id, $kiosk?->id)) {
            return response()->json(['message' => "You timed in at kiosk {$code}. Scan the QR code of that same kiosk to Time Out."], 422);
        }

        if ($request->boolean('preflight')) {
            $kiosk?->keepCodeFor($authenticatedUser, (string) $request->input('qr_code'), $request->shownDay());

            return response()->json([
                'success' => true,
                'preflight' => true,
                'mode' => $mode,
                'activity' => ['title' => $activity->title, 'location' => $day->location],
                'message' => 'Attendance checks passed. Capture your face photo to continue.',
            ]);
        }

        $isSelf = $userId === (int) $authenticatedUser->id;

        if ($isSelf && $authenticatedUser->hasRole('Participant') && ! $request->hasFile('face_photo')) {
            return response()->json(['message' => 'A face photo is required before attendance can be recorded.'], 422);
        }

        // and the student confirms they are at the activity (the checkbox under the photo)
        $agreed = $isSelf && $request->boolean('agreed');
        if ($isSelf && $authenticatedUser->hasRole('Participant') && ! $agreed) {
            return response()->json(['message' => 'Confirm that you are at the activity before submitting your attendance.'], 422);
        }

        $facePhotoPath = null;
        if ($request->hasFile('face_photo') && $isSelf) {
            // the file goes in the activity's folder; only its name is saved
            $facePhotoPath = $request->file('face_photo')->store(ActivityFiles::logs($activity), 'local');
            if (! $facePhotoPath) {
                return response()->json(['message' => 'The face photo could not be stored. Please try again.'], 500);
            }
        }

        // the same student's scan for this day already sent (a double scan): only the first one is queued
        $scanKey = "attendance-scan:{$activity->id}:{$userId}:{$day->slot()}:{$mode}";
        if (! Cache::add($scanKey, true, now()->addMinutes(2))) {
            if ($facePhotoPath) {
                Storage::disk('local')->delete($facePhotoPath);
            }

            return response()->json(['message' => 'Your attendance is already being recorded.'], 409);
        }

        $status = $mode === 'time-in' ? Attendance::timeInStatus($day, $now) : ($attendance->attended() ? $attendance->status : 'present');
        $remarks = $mode === 'time-in'
            ? 'Time In recorded.'
            : ($dayLabel ? 'Time out recorded after the day ended.' : 'Time out recorded after the activity ended.');

        // many students scan at once: each scan is saved by its own queued job (ProcessQRAttendanceJob), at the time of the scan
        ProcessQRAttendanceJob::dispatch([
            'activity_schedule_id' => $activity->id,
            'user_id' => $userId,
            'attendance_date' => $attendanceDate,
            'session' => $day->session,
            'mode' => $mode,
            'scanned_at' => $now->toIso8601String(),
            'status' => $status,
            'remarks' => $remarks,
            'latitude' => $mode === 'time-in' ? $request->input('latitude') : null,
            'longitude' => $mode === 'time-in' ? $request->input('longitude') : null,
            'accuracy' => $mode === 'time-in' ? $request->input('accuracy') : null,
            'distance_from_event' => $mode === 'time-in' && $geofenceResult ? $this->geofenceService->distanceInMeters(
                (float) $day->latitude,
                (float) $day->longitude,
                (float) $request->input('latitude'),
                (float) $request->input('longitude')
            ) : null,
            'face_photo' => $facePhotoPath ? basename($facePhotoPath) : null,
            'agreed' => $agreed,
            'kiosk_id' => $kiosk?->id,
        ]);
        // the kiosk shows a new QR code for the next student
        $kiosk?->codeUsed();

        $response = [
            'success' => true,
            'mode' => $mode,
            'status' => $status,
            'remark' => $remarks,
            'participant' => ParticipantCardResource::card($attendanceUser),
            'activity' => $activity->title,
            'day' => $dayLabel,
            // the Time Out is at the same one
            'kiosk' => $kiosk?->kiosk_code,
        ];

        if ($mode === 'time-in') {
            $response['message'] = ($dayLabel ? "{$dayLabel}: " : '').'Attendance recorded successfully.';
            $response['attendance_time'] = Present::date($now, 'g:i A');
        } else {
            $minutes = (int) $attendance->check_in_time->diffInMinutes($now);
            $response['message'] = ($dayLabel ? "{$dayLabel}: " : '').'Time out recorded successfully.';
            $response['attendance_time'] = Present::date($now, 'g:i A');
            $response['time_in'] = Present::date($attendance->check_in_time, 'g:i A');
            $response['time_out'] = Present::date($now, 'g:i A');
            $response['duration'] = intdiv($minutes, 60).'h '.($minutes % 60).'m';
        }

        if ($geofenceResult) {
            $response['distance'] = $geofenceResult['distance'];
            $response['accuracy'] = $geofenceResult['accuracy'];
            $response['verification_status'] = $geofenceResult['verification_status'];
        }

        return response()->json($response);
    }
}
