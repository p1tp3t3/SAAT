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
        'kiosk_out_id',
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

    /** The kiosk of the Time In, or null when it was not taken at one. */
    public function kiosk(): BelongsTo
    {
        return $this->belongsTo(Kiosk::class);
    }

    /** The kiosk of the Time Out. */
    public function kioskOut(): BelongsTo
    {
        return $this->belongsTo(Kiosk::class, 'kiosk_out_id');
    }

    /** The kiosks for a record: what every list, analytics and report loads (with / load), their kiosk numbers only. */
    public const KIOSKS = ['kiosk:id,kiosk_number', 'kioskOut:id,kiosk_number'];

    /** Where it was taken, for the reports: its kiosk number, "In: K-7QX4MB · Out: K-M3RT9A", or null when not at a kiosk. */
    public function kioskLabel(): ?string
    {
        [$in, $out] = [$this->kiosk?->kiosk_number, $this->kioskOut?->kiosk_number];

        return $in !== null && ($in === $out || ! $this->check_out_time)
            ? $in
            : (collect(['In' => $in, 'Out' => $out])->filter()->map(fn (string $name, string $when) => "{$when}: {$name}")->implode(' · ') ?: null);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
