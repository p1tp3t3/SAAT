<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * One day of an activity: its date, that day's start and end time, and where it is held (location name, venue
 * photo, and the map pin and radius check-in is verified against), and its own attendance QR code: a day's QR
 * only checks students in on that day, and its own status (pending, active, completed or cancelled). Attendance
 * is taken per day (attendances.activity_day_id). A day can also have its own students (own_audience: its programs, none
 * for every program, and year levels); without them it is for the activity's (see ActivitySchedule::audienceOf).
 *
 * A date can have several time slots (session 1, 2, ...), e.g. BSIT in the morning and BEED in the afternoon: each is a
 * "day" of its own here, with its times (Time In / Time Out), QR code, status, place, students and attendance.
 * slot() is what it is found by.
 */
class ActivityDay extends Model
{
    /** A date has at most this many time slots. */
    public const MAX_SESSIONS = 8;

    /** Registration (Time In) opens this many minutes before the start: the choices in the activity form. */
    public const REGISTRATION_MINUTES = [15, 30];

    public const DEFAULT_REGISTRATION_MINUTES = 30;

    public const STATUSES = ['pending', 'active', 'completed', 'cancelled'];

    /** A status as shown: "Incoming" for pending (not started yet), else the word itself ("Completed"). */
    public static function statusLabel(?string $status): string
    {
        return $status === 'pending' ? 'Incoming' : ucfirst((string) $status);
    }

    /** The place of a day (the same fields for every day, or different ones). */
    public const PLACE = ['location', 'venue_photo', 'latitude', 'longitude', 'geofence_radius'];

    protected $attributes = ['session' => 1];

    protected $fillable = ['activity_schedule_id', 'date', 'session', 'starts_at', 'ends_at', 'registration_minutes', 'qr_code', 'status', 'own_audience', 'program_scope', 'location', 'venue_photo', 'latitude', 'longitude', 'geofence_radius'];

    /** Its own students come with it (none when the day is for the activity's), and its kiosks. */
    protected $with = ['programs', 'yearLevels', 'sections', 'kiosks:id,kiosk_code'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'session' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'registration_minutes' => 'integer',
        'own_audience' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
        'geofence_radius' => 'integer',
    ];

    /** The schedule it is a day of. */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(ActivitySchedule::class, 'activity_schedule_id');
    }

    /** Its attendance records. */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** The programs the day is limited to, when it has its own students (none: every program). */
    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'activity_day_program')->orderBy('abbreviation');
    }

    /** The sections the day is limited to, when it has its own students (activity_day_section; see App\Support\Sections). */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(ProgramSection::class, 'activity_day_section')->orderBy('year_level')->orderBy('name');
    }

    /** The year levels the day is limited to, when it has its own students (none: every year level). */
    public function yearLevels(): HasMany
    {
        return $this->hasMany(ActivityDayYearLevel::class)->orderBy('year_level');
    }

    /** The kiosks that take its attendance (none: every kiosk of its organizer). */
    public function kiosks(): BelongsToMany
    {
        return $this->belongsToMany(Kiosk::class, 'activity_day_kiosk')->orderBy('kiosks.id');
    }

    /** Whether this kiosk (one of its organizer's) takes its attendance. */
    public function servedBy(?int $kioskId): bool
    {
        return $this->kiosks->isEmpty() || $this->kiosks->contains('id', $kioskId);
    }

    /** What a student is told at a kiosk that does not take their day's attendance, or null when it does. */
    public function refusalAt(?int $kioskId): ?string
    {
        return $this->servedBy($kioskId) ? null : "This kiosk is not for {$this->activity->title}. Go to kiosk ".$this->kiosks->pluck('kiosk_code')->join(', ', ' or ').'.';
    }

    /** The day has its own students (else it is for the activity's). */
    public function hasOwnAudience(): bool
    {
        return (bool) $this->own_audience;
    }

    /** The scope given for the day's own students, kept until syncAudience saves its programs. */
    private ?string $scopeGiven = null;

    /**
     * Who the day is for, as the forms and pages name it: null (the activity's students), all (its own, of every program)
     * or specific (its own, of its programs). Set, it is saved as own_audience; its programs by syncAudience.
     */
    protected function programScope(): Attribute
    {
        return Attribute::make(
            get: fn () => ! $this->own_audience ? null : ($this->scopeGiven ?? ($this->programs->isNotEmpty() ? 'specific' : 'all')),
            set: function ($value) {
                $this->scopeGiven = $value === null ? null : ($value === 'specific' ? 'specific' : 'all');

                return ['own_audience' => $value !== null];
            },
        );
    }

    /**
     * Saves the day's own programs (only for program_scope specific), year levels and sections (already kept to them:
     * Sections::keep).
     *
     * @param  array<int, int|string>  $programIds
     * @param  array<int, int|string>  $yearLevels
     * @param  array<int, int|string>  $sectionIds
     */
    public function syncAudience(array $programIds, array $yearLevels, array $sectionIds = []): void
    {
        $this->programs()->sync($this->program_scope === 'specific' ? array_values(array_unique(array_map('intval', $programIds))) : []);
        $this->scopeGiven = null;
        $this->yearLevels()->delete();
        if ($this->hasOwnAudience()) {
            $this->yearLevels()->createMany(array_map(fn (int $level) => ['year_level' => $level], array_values(array_unique(array_map('intval', $yearLevels)))));
        }
        $this->sections()->sync($this->hasOwnAudience() ? array_values(array_unique(array_map('intval', $sectionIds))) : []);
        $this->unsetRelation('programs')->unsetRelation('yearLevels')->unsetRelation('sections');
    }

    /**
     * The day a student is checked in on at a kiosk that shows this one. A kiosk takes attendance for all of its organizer's
     * activities of the date (e.g. one for the 1st Year and one for the 2nd Year at the same time), so a student this day is not
     * for gets their own: the latest that has opened, else the first to. This day itself when there is none.
     * (A date has one activity at most for a student: App\Support\AudienceConflicts.)
     */
    public function forStudent(User $student, CarbonInterface $at): self
    {
        if ($this->activity->isEligibleOn($student, $this)) {
            return $this;
        }

        $theirs = ActivitySchedule::query()
            ->notArchived()
            ->organizedBy((int) $this->activity->organizer_id)
            ->whereHas('activityDays', fn ($days) => $days->whereDate('date', $this->dateString()))
            ->get()
            ->flatMap(fn (ActivitySchedule $activity) => $activity->days()
                ->filter(fn (self $day) => $day->dateString() === $this->dateString() && $day->status !== 'cancelled' && $activity->isEligibleOn($student, $day))
                ->each(fn (self $day) => $day->setRelation('activity', $activity)))
            ->sortBy('starts_at');

        return $theirs->last(fn (self $day) => $day->opensAt()->lte($at)) ?? $theirs->first() ?? $this;
    }

    /** The day as 'Y-m-d' (an attendance record's attendance_date). */
    public function dateString(): string
    {
        return $this->date->format('Y-m-d');
    }

    /** What the day is found by: "2026-12-17", or for its other time slots "2026-12-17-2" (Attendance::slot is the same). */
    public function slot(): string
    {
        return self::slotOf($this->dateString(), $this->session);
    }

    public static function slotOf(string $date, int|string|null $session): string
    {
        return $date.((int) $session > 1 ? '-'.(int) $session : '');
    }

    /** How many minutes before its start registration (Time In) opens. */
    public function registrationMinutes(): int
    {
        return $this->registration_minutes ?? self::DEFAULT_REGISTRATION_MINUTES;
    }

    /** When registration (Time In) opens for this day: its minutes before it starts, but not before midnight of its date. */
    public function opensAt()
    {
        return $this->starts_at->copy()->subMinutes($this->registrationMinutes())->max($this->startOfDate());
    }

    /** When Time In closes: Attendance::LATE_MINUTES after the start (or at the end, if that is sooner). Who has not timed in by then is absent. */
    public function timeInClosesAt()
    {
        return $this->starts_at->copy()->addMinutes(Attendance::LATE_MINUTES)->min($this->ends_at);
    }

    /**
     * When attendance (Time In and Time Out) closes for this day: the end of its date, or its end time if that
     * runs past midnight. Attendance is only taken within the day.
     */
    public function closesAt()
    {
        return $this->startOfDate()->endOfDay()->max($this->ends_at);
    }

    /** Midnight at the start of the day's date (in the app's timezone). */
    private function startOfDate()
    {
        return $this->date->copy()->timezone(config('app.timezone'))->startOfDay();
    }

    /** The status the day's times give it at $at (a cancelled day stays cancelled). */
    public function statusAt($at): string
    {
        return match (true) {
            $this->status === 'cancelled' => 'cancelled',
            $at->lt($this->starts_at) => 'pending',
            $at->lte($this->ends_at) => 'active',
            default => 'completed',
        };
    }

    /** The days whose time has come since their status was saved: begun ones are active, ended ones completed. Before counting by status. */
    public static function updateStatuses(): void
    {
        static::query()->whereIn('status', ['pending', 'active'])->where('ends_at', '<', now())->update(['status' => 'completed']);
        static::query()->where('status', 'pending')->where('starts_at', '<=', now())->update(['status' => 'active']);
    }

    /** A new QR code for a day (the QR holds the check-in link with this code). */
    public static function newQrCode(): string
    {
        return Str::random(32);
    }

    /** The day has a map pin (check-in is verified against it). */
    public function hasPin(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /** The radius of the day's area in metres (the default when none is set). */
    public function radius(): int
    {
        return (int) ($this->geofence_radius ?? config('geofence.default_radius_meters', 100));
    }
}
