<?php

namespace App\Http\Requests\Modules\Shared;

use App\Http\Requests\Concerns\ThrottlesRequest;
use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Kiosk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Time In / Time Out from the participant activity page (JSON endpoint).
 * Attendance is only taken within the activity's day: from 15 or 30 minutes before the day starts (the activity's registration time; never before
 * midnight of its date) until the end of that date (Time In
 * only until 15 minutes after the start: the controller). Outside that, the scan is refused here (422, with
 * action_message saying when attendance opens, or that the day is over). On a date with several time slots it is
 * for the slot whose QR code was scanned: the morning's students can still Time Out once the afternoon has opened.
 */
class ScanAttendanceRequest extends FormRequest
{
    use ThrottlesRequest;

    /** The day of the activity this scan is for (set once the request is validated). */
    protected ?ActivityDay $attendanceDay = null;

    /** The kiosk whose QR code was scanned, and the day the kiosk showed it for. */
    protected ?Kiosk $kiosk = null;

    protected ?ActivityDay $shownDay = null;

    /** The day the scanned code is for: at a kiosk, the student's own (ActivityDay::forStudent). */
    protected ?ActivityDay $scannedDay = null;

    /** At most 10 check-ins a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [10, 60];
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'exists:users,id'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'face_photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'preflight' => ['nullable', 'boolean'],
            // the student ticked "I confirm I am at this activity" (required with their photo)
            'agreed' => ['nullable', 'boolean'],
            'source' => ['nullable', 'in:manual,qr'],
            'qr_code' => ['nullable', 'string', 'max:2048'],
        ];
    }

    /** The scan is within an activity day (an archived activity is answered by the controller). */
    protected function passedValidation(): void
    {
        $activity = $this->route('activity');
        if (! $activity instanceof ActivitySchedule || $activity->isArchived()) {
            return;
        }

        $now = now()->timezone(config('app.timezone'));
        $code = $this->filled('qr_code') ? (string) $this->input('qr_code') : null;
        $this->shownDay = $this->scannedDay = $activity->dayOfCode($code);
        $this->kiosk = $activity->kioskOfCode($code);
        if ($this->kiosk && $this->shownDay) {
            // a kiosk is for all of its organizer's activities of the day: the student's own one
            $this->scannedDay = $this->shownDay->setRelation('activity', $activity)->forStudent($this->user(), $now);
            $activity = $this->scannedDay->activity;

            if ($this->scannedDay !== $this->shownDay && $refusal = $this->scannedDay->refusalAt($this->kiosk->id)) {
                throw new HttpResponseException(response()->json(['message' => $refusal], 422));
            }
        }

        // the latest day whose check-in has opened (an activity of several days has one per day)
        $day = $activity->dayAt($now);

        // today has several time slots: the one the scanned code is for
        $scanned = $this->scannedDay;
        if ($scanned && $scanned->dateString() === $now->toDateString() && $activity->sessionsOn($scanned->dateString())->count() > 1) {
            $opensAt = $scanned->opensAt()->timezone(config('app.timezone'));
            if ($now->lt($opensAt)) {
                $this->refuse([
                    'action_message' => 'Time In is not yet available. Attendance for '.($activity->dayLabel($scanned) ?? 'this activity').' opens at '.$opensAt->format('g:i A').'.',
                    'attendance_opens_at' => $opensAt->toIso8601String(),
                ]);
            }
            $day = $scanned;
        }

        if (! $day) {
            $first = $activity->days()->first();
            $opensAt = $first ? $first->opensAt()->timezone(config('app.timezone')) : null;

            $this->refuse([
                'action_message' => $opensAt
                    ? 'Time In is not yet available. Attendance opens at '.$opensAt->format($opensAt->isSameDay($now) ? 'g:i A' : 'M d, g:i A').'.'
                    : 'This activity has no schedule yet.',
                'attendance_opens_at' => $opensAt?->toIso8601String(),
            ]);
        }

        // once the day is over, neither Time In nor Time Out is accepted
        if ($now->gt($day->closesAt())) {
            $this->refuse([
                'action_message' => 'Attendance for '.($activity->dayLabel($day) ?? 'this activity').' was only open on '.$day->date->format('M d, Y').'.',
            ]);
        }

        $this->attendanceDay = $day;
    }

    /** The activity day this scan is for (within its attendance hours). */
    public function attendanceDay(): ?ActivityDay
    {
        return $this->attendanceDay;
    }

    /** The activity this scan is for: the student's own one at a kiosk, else the one of the link. */
    public function activity(): ActivitySchedule
    {
        return $this->kiosk ? $this->scannedDay->activity : $this->route('activity');
    }

    public function scannedDay(): ?ActivityDay
    {
        return $this->scannedDay;
    }

    public function shownDay(): ?ActivityDay
    {
        return $this->shownDay;
    }

    public function kiosk(): ?Kiosk
    {
        return $this->kiosk;
    }

    /** Refuses the scan: 422 with the scanner's message and the reason. */
    private function refuse(array $details): never
    {
        throw new HttpResponseException(response()->json(['message' => 'Attendance is not currently available for this activity.', ...$details], 422));
    }

    public function messages(): array
    {
        return [
            'face_photo.image' => 'The captured photo must be an image.',
            'face_photo.max' => 'The captured photo may not be larger than 5 MB.',
        ];
    }
}
