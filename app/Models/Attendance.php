<?php

namespace App\Models;

use App\Models\Concerns\OnActivityDay;
use App\Support\ActivityFiles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A student's attendance on a day (time slot) of an activity (OnActivityDay): present, late or absent, where they were at
 * Time In, and the kiosk it was taken at. Its Time In and Time Out are attendance_marks rows, read and set here as
 * check_in_time, face_photo and agreed_at (Time In) and check_out_time, face_photo_out and agreed_out_at (Time Out).
 */
class Attendance extends Model
{
    use OnActivityDay;

    protected $fillable = [
        'user_id',
        'status',
        'remarks',
        'latitude',
        'longitude',
        'accuracy',
        'distance_from_event',
        'kiosk_id',
        // (attendance_marks)
        'check_in_time',
        'check_out_time',
        'face_photo',
        'face_photo_out',
        'agreed_at',
        'agreed_out_at',
    ];

    /** Its Time In and Time Out come with it. */
    protected $with = ['marks'];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'accuracy' => 'float',
        'distance_from_event' => 'float',
    ];

    protected $hidden = ['marks', 'day'];

    /** [attribute => [mark type, its column]] */
    private const MARKS = [
        'check_in_time' => ['in', 'marked_at'],
        'face_photo' => ['in', 'face_photo'],
        'agreed_at' => ['in', 'agreed_at'],
        'check_out_time' => ['out', 'marked_at'],
        'face_photo_out' => ['out', 'face_photo'],
        'agreed_out_at' => ['out', 'agreed_at'],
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

    /** Its Time In and Time Out (attendance_marks). */
    public function marks(): HasMany
    {
        return $this->hasMany(AttendanceMark::class);
    }

    /** Its Time In (for queries: whereHas, has). */
    public function timeIn(): HasOne
    {
        return $this->hasOne(AttendanceMark::class)->where('type', 'in');
    }

    /** Its Time Out (for queries: whereHas, has). */
    public function timeOut(): HasOne
    {
        return $this->hasOne(AttendanceMark::class)->where('type', 'out');
    }

    /** Ordered by the time of the Time In (newest first by default). */
    public function scopeLatestTimeIn(Builder $query, string $direction = 'desc'): Builder
    {
        return $query->orderBy(AttendanceMark::query()->select('marked_at')->whereColumn('attendance_marks.attendance_id', $query->qualifyColumn('id'))->where('type', 'in')->limit(1), $direction);
    }

    /** With a Time In within this period (either end may be left out). */
    public function scopeTimedInBetween(Builder $query, ?\DateTimeInterface $from, ?\DateTimeInterface $to): Builder
    {
        return $query->whereHas('timeIn', fn (Builder $mark) => $mark
            ->when($from, fn (Builder $after) => $after->where('marked_at', '>=', $from))
            ->when($to, fn (Builder $before) => $before->where('marked_at', '<=', $to)));
    }

    protected function checkInTime(): Attribute
    {
        return $this->markAttribute('check_in_time');
    }

    protected function facePhoto(): Attribute
    {
        return $this->markAttribute('face_photo');
    }

    protected function agreedAt(): Attribute
    {
        return $this->markAttribute('agreed_at');
    }

    protected function checkOutTime(): Attribute
    {
        return $this->markAttribute('check_out_time');
    }

    protected function facePhotoOut(): Attribute
    {
        return $this->markAttribute('face_photo_out');
    }

    protected function agreedOutAt(): Attribute
    {
        return $this->markAttribute('agreed_out_at');
    }

    /** One of the MARKS, read from and set on its mark. */
    private function markAttribute(string $name): Attribute
    {
        [$type, $column] = self::MARKS[$name];

        return Attribute::make(
            get: fn () => $this->mark($type)?->{$column},
            set: function ($value) use ($type, $column) {
                $mark = $this->mark($type);
                if (! $mark) {
                    $mark = new AttendanceMark(['type' => $type]);
                    $this->setRelation('marks', $this->marks->push($mark));
                }
                $mark->{$column} = $value;

                return [];
            },
        )->withoutObjectCaching();
    }

    /** Its Time In (in) or Time Out (out), saved or not yet. */
    private function mark(string $type): ?AttendanceMark
    {
        if (! $this->relationLoaded('marks')) {
            $this->setRelation('marks', $this->exists ? $this->marks()->get() : new EloquentCollection);
        }

        return $this->getRelation('marks')->firstWhere('type', $type);
    }

    /** Saves its Time In and Time Out with it (one that has no time any more is removed). */
    protected static function booted(): void
    {
        static::saved(function (Attendance $attendance) {
            if (! $attendance->relationLoaded('marks')) {
                return;
            }
            $kept = $attendance->marks->filter(function (AttendanceMark $mark) use ($attendance) {
                if ($mark->marked_at === null) {
                    $mark->exists && $mark->delete();

                    return false;
                }
                $mark->attendance_id = $attendance->id;
                $mark->save();

                return true;
            });
            $attendance->setRelation('marks', $kept->values());
        });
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
