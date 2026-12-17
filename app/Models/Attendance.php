<?php

namespace App\Models;

use App\Support\ActivityFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    protected $attributes = ['session' => 1];

    protected $fillable = [
        'activity_schedule_id',
        'user_id',
        'attendance_date',
        'session',
        'check_in_time',
        'check_out_time',
        'status',
        'remarks',
        'latitude',
        'longitude',
        'accuracy',
        'distance_from_event',
        'face_photo',
        'face_photo_out',
        'agreed_at',
        'agreed_out_at',
        'kiosk_id',
        'marked_at',
    ];

    protected $casts = [
        'attendance_date' => 'date:Y-m-d',
        'session' => 'integer',
        'check_in_time' => 'datetime',
        'check_out_time' => 'datetime',
        'latitude' => 'float',
        'longitude' => 'float',
        'accuracy' => 'float',
        'distance_from_event' => 'float',
        'marked_at' => 'datetime',
        'agreed_at' => 'datetime',
        'agreed_out_at' => 'datetime',
    ];

    protected $hidden = [
        'face_photo',
        'face_photo_out',
    ];

    /** A Time In before the day's start is on time; from the start, late for this many minutes; then Time In is closed: absent. */
    public const LATE_MINUTES = 15;

    /** The statuses that count as attended (rates, reports, analyses): late counts in full. */
    public const ATTENDED = ['present', 'late'];

    /** present before the day's start, late from it, absent once Time In has closed (ActivityDay::timeInClosesAt). */
    public static function timeInStatus(ActivityDay $day, \DateTimeInterface $at): string
    {
        return match (true) {
            $at < $day->starts_at => 'present',
            $at <= $day->timeInClosesAt() => 'late',
            default => 'absent',
        };
    }

    public function attended(): bool
    {
        return in_array($this->status, self::ATTENDED, true);
    }

    /** A check-in photo's path on the "local" disk (type: in | out), or null. */
    public function photoPath(string $type = 'in'): ?string
    {
        $filename = $type === 'out' ? $this->face_photo_out : $this->face_photo;

        return $filename ? ActivityFiles::log($this, $filename) : null;
    }

    /** A record without a day (one made before days existed, or by hand) belongs to its activity's first day. */
    protected static function booted(): void
    {
        static::creating(function (Attendance $attendance) {
            if ($attendance->attendance_date === null && $attendance->activity_schedule_id) {
                $first = ActivityDay::query()->where('activity_schedule_id', $attendance->activity_schedule_id)->orderBy('starts_at')->first();
                $attendance->attendance_date = $first?->dateString() ?? now()->toDateString();
                $attendance->session = $first?->session ?? 1;
            }
        });
    }

    /** The day of the activity this record is for, as 'Y-m-d'. */
    public function dayDate(): ?string
    {
        return $this->attendance_date?->format('Y-m-d') ?? $this->activity?->start_date?->format('Y-m-d');
    }

    /** The day (time slot) of the activity this record is for (ActivityDay::slot). */
    public function slot(): ?string
    {
        $date = $this->dayDate();

        return $date === null ? null : ActivityDay::slotOf($date, $this->session);
    }

    /** Attended (present) on a day of the activity that has ended: it counts in rates and totals. */
    public function countsAsAttendedDay(): bool
    {
        return $this->activity
            && $this->activity->status !== 'cancelled'
            && in_array($this->slot(), $this->activity->endedDays()->map->slot()->all(), true);
    }

    /** The schedule of the activity it is for. */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(ActivitySchedule::class, 'activity_schedule_id');
    }

    /** The kiosk it was taken at, the Time In and the Time Out, or null when it was not at one. */
    public function kiosk(): BelongsTo
    {
        return $this->belongsTo(Kiosk::class);
    }

    /**
     * A Time Out is taken at the kiosk of the Time In: the code of that kiosk when this is another one (or none), else null.
     * A Time In that was not taken at a kiosk can Time Out anywhere.
     */
    public static function otherKiosk(?int $timeInKioskId, ?int $kioskId): ?string
    {
        return $timeInKioskId && $timeInKioskId !== $kioskId ? Kiosk::whereKey($timeInKioskId)->value('kiosk_code') : null;
    }

    /** The kiosk of a record: what every list, analytics and report loads (with / load), its kiosk code only. */
    public const KIOSK = 'kiosk:id,kiosk_code';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
