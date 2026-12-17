<?php

namespace App\Jobs;

use App\Events\AttendanceEvent;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Support\ActivityFiles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Saves one checked attendance scan (a Time In or a Time Out): every scan is one job on the queue, so many students
 * scanning at once are written one after another. The scan request has already checked it (AttendanceController::scan);
 * the time is the moment of the scan, not of the job, so a job that waits never makes anyone late.
 * A second scan of the same student and day that got queued too is ignored here (the first one counts).
 */
class ProcessQRAttendanceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  array{activity_schedule_id: int, user_id: int, attendance_date: string, session: ?string, mode: string,
     *     scanned_at: string, status: string, remarks: string, latitude: mixed, longitude: mixed, accuracy: mixed,
     *     distance_from_event: ?float, face_photo: ?string, agreed: bool, kiosk_id?: ?int}  $scan
     */
    public function __construct(public array $scan) {}

    public function handle(): void
    {
        $scan = $this->scan;
        $at = Carbon::parse($scan['scanned_at']);

        try {
            $attendance = DB::transaction(function () use ($scan, $at) {
                $attendance = Attendance::query()
                    ->where('activity_schedule_id', $scan['activity_schedule_id'])
                    ->where('user_id', $scan['user_id'])
                    ->whereDate('attendance_date', $scan['attendance_date'])
                    ->where('session', $scan['session'])
                    ->lockForUpdate()
                    ->first();

                if ($scan['mode'] === 'time-in') {
                    if ($attendance?->check_in_time) {
                        return null;
                    }

                    $attendance ??= new Attendance([
                        'activity_schedule_id' => $scan['activity_schedule_id'],
                        'user_id' => $scan['user_id'],
                        'attendance_date' => $scan['attendance_date'],
                        'session' => $scan['session'],
                    ]);
                    $attendance->fill([
                        'check_in_time' => $at,
                        'status' => $scan['status'],
                        'remarks' => $scan['remarks'],
                        'latitude' => $scan['latitude'],
                        'longitude' => $scan['longitude'],
                        'accuracy' => $scan['accuracy'],
                        'distance_from_event' => $scan['distance_from_event'],
                        'marked_at' => $at,
                        'kiosk_id' => $scan['kiosk_id'] ?? null,
                    ]);
                    if ($scan['face_photo']) {
                        $attendance->face_photo = $scan['face_photo'];
                    }
                    if ($scan['agreed']) {
                        $attendance->agreed_at = $at;
                    }
                } else {
                    if (! $attendance?->check_in_time || $attendance->check_out_time) {
                        return null;
                    }

                    $attendance->fill([
                        'check_out_time' => $at,
                        // a late Time In stays late
                        'status' => $attendance->attended() ? $attendance->status : 'present',
                        'remarks' => $scan['remarks'],
                        // (the same kiosk; a Time In that was not at one gets this one)
                        'kiosk_id' => $attendance->kiosk_id ?? $scan['kiosk_id'] ?? null,
                    ]);
                    if ($scan['face_photo']) {
                        $attendance->face_photo_out = $scan['face_photo'];
                    }
                    if ($scan['agreed']) {
                        $attendance->agreed_out_at = $at;
                    }
                }

                $attendance->save();

                return $attendance;
            });
        } catch (UniqueConstraintViolationException) {
            // another job saved this student's Time In first
            $attendance = null;
        }

        $activity = ActivitySchedule::find($scan['activity_schedule_id']);

        if (! $attendance) {
            // nothing saved: its photo is not kept
            if ($scan['face_photo'] && $activity) {
                Storage::disk('local')->delete(ActivityFiles::logs($activity).'/'.$scan['face_photo']);
            }

            return;
        }

        // the activity's attendance log and kiosk refresh at once; a broadcast server that is down never
        // stops the check-in (the pages still refresh on their own)
        try {
            AttendanceEvent::dispatch($activity, $attendance->load('user:id,email'), $scan['mode']);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
