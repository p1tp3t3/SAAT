<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Shared\RejectAttendanceRequest;
use App\Http\Resources\Modules\Shared\AttendanceRequestResource;
use App\Jobs\ProcessQRAttendanceJob;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Support\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The attendance requests sent at the kiosk by ID number (KioskController::submit): the organizers approve them (they become
 * attendance, at the time the student submitted them) or reject them with a reason.
 */
class AttendanceRequestController extends Controller
{
    use ManagesActivities;

    /** How many the page lists: the pending ones first, then the latest. */
    private const LIMIT = 1000;

    public function index(Request $request): Response
    {
        abort_unless($request->user()->seesAttendance(), 403);

        return Inertia::render('Shared/Attendance/Requests', [
            'requests' => AttendanceRequestResource::many(AttendanceRequest::query()
                ->reviewableBy($request->user())
                ->with(['user.latestEnrollment.program', 'activity', 'kiosk', 'reviewer'])
                ->orderByRaw("status = 'pending' desc")
                ->latest('submitted_at')
                ->latest('id')
                ->limit(self::LIMIT)
                ->get()),
        ]);
    }

    public function photo(AttendanceRequest $attendanceRequest)
    {
        $this->authorizeReview($attendanceRequest);

        return $this->photoFile($attendanceRequest->photoPath());
    }

    public function approve(AttendanceRequest $attendanceRequest): JsonResponse
    {
        $this->authorizeReview($attendanceRequest);

        $name = $attendanceRequest->user->name;
        $day = $attendanceRequest->day();
        $attendance = $attendanceRequest->attendance();
        $timeIn = $attendanceRequest->mode === 'time-in';
        $timeInKiosk = $timeIn ? null : Attendance::otherKiosk($attendance?->kiosk_id, $attendanceRequest->kiosk_id);

        $problem = match (true) {
            ! $day => 'The schedule no longer has this day. Reject this request.',
            $timeIn && (bool) $attendance?->check_in_time => "{$name} already has a Time In for this day. Reject this request.",
            ! $timeIn && ! $attendance?->check_in_time => "{$name} has no Time In for this day. Approve their Time In first.",
            ! $timeIn && (bool) $attendance?->check_out_time => "{$name} already has a Time Out for this day. Reject this request.",
            (bool) $timeInKiosk => "{$name} timed in at kiosk {$timeInKiosk}, so the Time Out must be at that kiosk too. Reject this request.",
            default => null,
        };
        if ($problem) {
            return response()->json(['message' => $problem], 422);
        }
        if (! $this->review($attendanceRequest, 'approved')) {
            return response()->json(['message' => 'This request has already been reviewed.'], 409);
        }

        try {
            // saved at once (not left on the queue): the organizer sees it, and the Time Out can be approved next
            ProcessQRAttendanceJob::dispatchSync([
                'activity_schedule_id' => $attendanceRequest->activity_schedule_id,
                'user_id' => $attendanceRequest->user_id,
                'attendance_date' => $attendanceRequest->attendance_date->format('Y-m-d'),
                'session' => $attendanceRequest->session,
                'mode' => $attendanceRequest->mode,
                'scanned_at' => $attendanceRequest->submitted_at->toIso8601String(),
                'status' => $timeIn ? Attendance::timeInStatus($day, $attendanceRequest->submitted_at) : ($attendance->attended() ? $attendance->status : 'present'),
                'remarks' => $attendanceRequest->modeLabel().' by ID number at the kiosk, approved by the organizer.',
                'latitude' => null,
                'longitude' => null,
                'accuracy' => null,
                'distance_from_event' => null,
                'face_photo' => $attendanceRequest->face_photo,
                'agreed' => true,
                'kiosk_id' => $attendanceRequest->kiosk_id,
            ]);
        } catch (Throwable $exception) {
            // nothing was saved: it waits for review again
            $attendanceRequest->update(['status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null]);

            throw $exception;
        }

        return response()->json(['message' => "{$name}'s {$attendanceRequest->modeLabel()} was approved."]);
    }

    public function reject(RejectAttendanceRequest $request, AttendanceRequest $attendanceRequest): JsonResponse
    {
        $this->authorizeReview($attendanceRequest);

        $reason = $request->validated('reason');
        if (! $this->review($attendanceRequest, 'rejected', $reason)) {
            return response()->json(['message' => 'This request has already been reviewed.'], 409);
        }
        ActivityLog::details(['reason' => $reason]);

        return response()->json(['message' => "{$attendanceRequest->user->name}'s {$attendanceRequest->modeLabel()} was rejected."]);
    }

    /** Marks a pending request as reviewed; false when someone already did (two organizers at once: the first one counts). */
    private function review(AttendanceRequest $attendanceRequest, string $status, ?string $reason = null): bool
    {
        $claimed = AttendanceRequest::whereKey($attendanceRequest->id)->where('status', 'pending')->update([
            'status' => $status,
            'reason' => $reason,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);
        $attendanceRequest->refresh();

        return $claimed === 1;
    }

    private function authorizeReview(AttendanceRequest $attendanceRequest): void
    {
        abort_unless(auth()->user()->seesAttendance()
            && AttendanceRequest::query()->reviewableBy(auth()->user())->whereKey($attendanceRequest->id)->exists(), 403);
    }
}
