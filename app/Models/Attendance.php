<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    protected $attributes = ['session' => 1];

    protected $fillable = [
        'activity_id',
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
        'verification_method',
        'face_photo',
        'face_photo_out',
        'agreed_at',
        'agreed_out_at',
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

    /** The folder of check-in photos on the "local" disk (the database keeps only the file names). */
    public const PHOTO_DIRECTORY = 'attendance-photos';

    /** A Time In more than this many minutes after the day's start is late. */
    public const LATE_AFTER_MINUTES = 15;

    /** The statuses that count as attended (rates, reports, analyses): late counts in full. */
    public const ATTENDED = ['present', 'late'];

    /** present, or late when timed in more than LATE_AFTER_MINUTES after the day's start. */
    public static function timeInStatus(ActivitySchedule $day, \DateTimeInterface $at): string
    {
        return $at > $day->starts_at->copy()->addMinutes(self::LATE_AFTER_MINUTES) ? 'late' : 'present';
    }

    public function attended(): bool
    {
        return in_array($this->status, self::ATTENDED, true);
    }

    /** A check-in photo's path on the "local" disk (type: in | out), or null. */
    public function photoPath(string $type = 'in'): ?string
    {
        $filename = $type === 'out' ? $this->face_photo_out : $this->face_photo;

        return $filename ? self::PHOTO_DIRECTORY.'/'.basename($filename) : null;
    }

    /** A record without a day (one made before days existed, or by hand) belongs to its activity's first day. */
    protected static function booted(): void
    {
        static::creating(function (Attendance $attendance) {
            if ($attendance->attendance_date === null && $attendance->activity_id) {
                $first = ActivitySchedule::query()->where('activity_id', $attendance->activity_id)->orderBy('starts_at')->first();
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

    /** The day (time slot) of the activity this record is for (ActivitySchedule::slot). */
    public function slot(): ?string
    {
        $date = $this->dayDate();

        return $date === null ? null : ActivitySchedule::slotOf($date, $this->session);
    }

    /** Attended (present) on a day of the activity that has ended: it counts in rates and totals. */
    public function countsAsAttendedDay(): bool
    {
        return $this->activity
            && $this->activity->status !== 'cancelled'
            && in_array($this->slot(), $this->activity->endedDays()->map->slot()->all(), true);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
