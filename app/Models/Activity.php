<?php

namespace App\Models;

use App\Support\RouteKey;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Activity extends Model
{
    /** Page addresses carry the encrypted id (/admin/activities/{key}), not the number (App\Support\RouteKey). */
    public function getRouteKey(): string
    {
        return RouteKey::encode((int) $this->getKey(), 'activity');
    }

    /** {activity} in a route: the encrypted id; a plain number or a changed key is "not found". */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        $id = $field === null ? RouteKey::decode((string) $value, 'activity') : null;

        return $id === null ? null : $this->newQuery()->whereKey($id)->first();
    }

    /** Activities in use (not archived): the activity lists, the student pages, check-in. */
    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->whereNotNull('archived_at');
    }

    /** Archived: kept for its attendance records (reports, analytics, history), hidden and closed to attendance. */
    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    protected $attributes = [
        'program_scope' => 'all',
    ];

    /** Its days come with it (activity_schedules: its dates and places), and the programs it is limited to (activity_program). */
    protected $with = ['schedules', 'programs'];

    protected $fillable = [
        'title',
        'description',
        'organizer_id',
        'program_scope',
        'poster',
        'year_levels',
        'archived_at',
    ];

    protected $casts = [
        'archived_at' => 'datetime',
        'year_levels' => 'array',
    ];

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** The days the activity runs, each with its own times (activity_schedules), first day first. */
    public function schedules(): HasMany
    {
        return $this->hasMany(ActivitySchedule::class)->orderBy('starts_at');
    }

    /**
     * The activity's days, first day first.
     *
     * @return Collection<int, ActivitySchedule>
     */
    public function days(): Collection
    {
        if (! $this->relationLoaded('schedules')) {
            $this->setRelation('schedules', $this->exists ? $this->schedules()->get() : collect());
        }

        return $this->schedules->sortBy('starts_at')->values();
    }

    /** When it starts: its first day's start (null without a schedule). */
    protected function startDate(): Attribute
    {
        return Attribute::get(fn () => $this->days()->first()?->starts_at);
    }

    /** When it ends: its last day's end (null without a schedule). */
    protected function endDate(): Attribute
    {
        return Attribute::get(fn () => $this->days()->max('ends_at'));
    }

    /**
     * The day whose place applies now: the day check-in is for (Activity::dayAt), else the first day.
     * The activity's location, latitude, longitude and geofence_radius are this day's.
     */
    public function placeDay(?CarbonInterface $at = null): ?ActivitySchedule
    {
        return $this->dayAt($at ?? now()) ?? $this->days()->first();
    }

    /**
     * Its status, from its days' (each day has its own): cancelled when every day is; active while a day runs or
     * between its days; pending before, completed after (cancelled days left out).
     */
    protected function status(): Attribute
    {
        return Attribute::get(function () {
            $statuses = $this->days()->pluck('status');

            return match (true) {
                $statuses->isEmpty() => 'pending',
                $statuses->every(fn ($status) => $status === 'cancelled') => 'cancelled',
                $statuses->contains('active') || ($statuses->contains('completed') && $statuses->contains('pending')) => 'active',
                $statuses->contains('pending') => 'pending',
                default => 'completed',
            };
        });
    }

    /**
     * With one of these statuses (see the status attribute: worked out from the days' statuses).
     *
     * @param  string|array<int, string>  $statuses
     */
    public function scopeStatus(Builder $query, string|array $statuses): Builder
    {
        $days = fn (array $in) => fn (Builder $day) => $day->whereIn('status', $in);

        return $query->where(function (Builder $any) use ($statuses, $days) {
            foreach ((array) $statuses as $status) {
                $any->orWhere(fn (Builder $one) => match ($status) {
                    'active' => $one->whereHas('schedules', $days(['active']))
                        ->orWhere(fn (Builder $between) => $between->whereHas('schedules', $days(['completed']))->whereHas('schedules', $days(['pending']))),
                    'pending' => $one->whereHas('schedules', $days(['pending']))->whereDoesntHave('schedules', $days(['active', 'completed'])),
                    'completed' => $one->whereHas('schedules', $days(['completed']))->whereDoesntHave('schedules', $days(['active', 'pending'])),
                    'cancelled' => $one->has('schedules')->whereDoesntHave('schedules', $days(['pending', 'active', 'completed'])),
                    default => $one->whereRaw('1 = 0'),
                });
            }
        });
    }

    /** The QR code of the day whose place applies now (each day has its own; see ActivitySchedule::qr_code). */
    protected function qrCode(): Attribute
    {
        return Attribute::get(fn () => $this->placeDay()?->qr_code);
    }

    protected function location(): Attribute
    {
        return Attribute::get(fn () => $this->placeDay()?->location);
    }

    protected function latitude(): Attribute
    {
        return Attribute::get(fn () => $this->placeDay()?->latitude);
    }

    protected function longitude(): Attribute
    {
        return Attribute::get(fn () => $this->placeDay()?->longitude);
    }

    protected function geofenceRadius(): Attribute
    {
        return Attribute::get(fn () => $this->placeDay()?->radius());
    }

    /** Its days have different places. */
    public function hasSeveralPlaces(): bool
    {
        return $this->days()->map(fn (ActivitySchedule $day) => [$day->location, $day->latitude, $day->longitude, $day->geofence_radius, $day->venue_photo])->unique()->count() > 1;
    }

    /** Ordered by when they start (their first day). */
    public function scopeOrderByStart(Builder $query, string $direction = 'asc'): Builder
    {
        return $query->orderBy(
            ActivitySchedule::query()->selectRaw('MIN(starts_at)')->whereColumn('activity_schedules.activity_id', 'activities.id'),
            $direction,
        );
    }

    /** With a day starting between $from and $to. */
    public function scopeStartingBetween(Builder $query, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $query->whereHas('schedules', fn (Builder $days) => $days->whereBetween('starts_at', [$from, $to]));
    }

    /** Started before $at (its first day). */
    public function scopeStartedBefore(Builder $query, CarbonInterface $at): Builder
    {
        return $query->whereHas('schedules', fn (Builder $days) => $days->where('starts_at', '<', $at));
    }

    /** With a schedule (at least one day). */
    public function scopeScheduled(Builder $query): Builder
    {
        return $query->has('schedules');
    }

    /** How many days the activity runs (each is a separate attendance). */
    public function dayCount(): int
    {
        return max(1, $this->days()->count());
    }

    /**
     * Its days as 'Y-m-d' strings.
     *
     * @return array<int, string>
     */
    public function dayDates(): array
    {
        return $this->days()->map(fn (ActivitySchedule $day) => $day->dateString())->all();
    }

    /** Days that have ended by $at (their attendance is due); cancelled days are not held. */
    public function endedDays(?CarbonInterface $at = null): Collection
    {
        $at ??= now();

        return $this->days()->filter(fn (ActivitySchedule $day) => $day->status !== 'cancelled' && $day->ends_at->lte($at))->values();
    }

    /**
     * The day a check-in at $at is for: the latest day whose check-in has opened (30 minutes before it starts).
     * Before then, null. After a day ends, it stays that day (Time Out) until the next day opens.
     */
    public function dayAt(CarbonInterface $at): ?ActivitySchedule
    {
        return $this->days()->filter(fn (ActivitySchedule $day) => $day->opensAt()->lte($at))->last();
    }

    /** "Day 2 (Dec 03)" for activities of several days, null for a one-day activity. */
    public function dayLabel(ActivitySchedule $day): ?string
    {
        $dates = $this->dayDates();
        if (count($dates) < 2) {
            return null;
        }

        $index = array_search($day->dateString(), $dates, true);

        return 'Day '.(($index === false ? 0 : $index) + 1).' ('.$day->date->format('M d').')';
    }

    /**
     * Replaces the schedule with these days: [date, starts_at, ends_at] and the day's place (location,
     * venue_photo, latitude, longitude, geofence_radius). A day without a pin gets the campus. Each day keeps
     * its QR code (QR codes already printed keep working) and status; a new day gets a new code and is pending.
     *
     * @param  array<int, array<string, mixed>>  $days
     */
    public function syncSchedule(array $days): void
    {
        $days = collect($days)->sortBy('starts_at')->values();
        if ($days->isEmpty()) {
            return;
        }

        $previous = $this->schedules()->get()->keyBy(fn (ActivitySchedule $day) => $day->dateString());

        $this->schedules()->delete();
        foreach ($days as $day) {
            $this->schedules()->create([
                ...$day,
                'qr_code' => $day['qr_code'] ?? $previous->get($day['date'])?->qr_code ?? ActivitySchedule::newQrCode(),
                'status' => $day['status'] ?? $previous->get($day['date'])?->status ?? 'pending',
                'latitude' => $day['latitude'] ?? config('geofence.default_latitude'),
                'longitude' => $day['longitude'] ?? config('geofence.default_longitude'),
                'geofence_radius' => $day['geofence_radius'] ?? config('geofence.default_radius_meters', 100),
            ]);
        }

        $this->unsetRelation('schedules');
    }

    /** The programs the activity is limited to (program_scope = specific; none when it is open to all programs). */
    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'activity_program')->withTimestamps()->orderBy('abbreviation');
    }

    /**
     * Program ids this activity is limited to (empty when it is open to all programs).
     */
    public function programIds(): array
    {
        if (($this->program_scope ?? 'all') !== 'specific') {
            return [];
        }

        return $this->programs->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Year levels (1-4) the activity is limited to, for all programs or for its specific ones (empty = every year level).
     */
    public function yearLevels(): array
    {
        return array_values(array_map('intval', $this->year_levels ?? []));
    }

    /**
     * Saves the programs the activity is limited to (activity_program); none unless program_scope is specific.
     *
     * @param  array<int, int|string>  $programIds
     */
    public function syncPrograms(array $programIds): void
    {
        $this->programs()->sync(($this->program_scope ?? 'all') === 'specific' ? array_values(array_unique(array_map('intval', $programIds))) : []);
        $this->unsetRelation('programs');
    }

    /**
     * The user can attend when the activity is open to their program (all programs, or one of its specific ones)
     * and, when it is limited to year levels, to their year level (from their enrollment in the current semester).
     */
    public function isEligibleFor(User $user): bool
    {
        if (($this->program_scope ?? 'all') === 'specific') {
            $programId = $user->program_id;
            if ($programId === null || ! in_array($programId, $this->programIds(), true)) {
                return false;
            }
        }

        $levels = $this->yearLevels();

        return $levels === [] || in_array($user->currentEnrollment?->year_level, $levels, true);
    }

    /**
     * Activities the students of any of these programs can attend: open to all programs, or to specific ones including one of them.
     *
     * @param  array<int, int>  $programIds
     */
    /** Whether the user sees every activity on the staff pages (administrators and activity organizers; program heads see their own). */
    public static function visibleToStaff(User $user): bool
    {
        return $user->hasRole(['Administrator', 'Activity Organizer']);
    }

    /** Whether the user may change the activity (edit, archive, status): administrators, and the organizer who created it. */
    public static function canBeManagedBy(self $activity, User $user): bool
    {
        return $user->hasRole('Administrator')
            || ($user->organizesActivities() && (int) $activity->organizer_id === (int) $user->id);
    }

    public function scopeForPrograms(Builder $query, array $programIds): Builder
    {
        return $query->where(function (Builder $scope) use ($programIds) {
            $scope->whereNull('program_scope')->orWhere('program_scope', 'all');

            if ($programIds !== []) {
                $scope->orWhere(fn (Builder $specific) => $specific
                    ->where('program_scope', 'specific')
                    ->whereHas('programs', fn (Builder $programs) => $programs->whereIn('program.id', array_map('intval', $programIds))));
            }
        });
    }

    /** Activities the user can attend (see isEligibleFor). */
    public function scopeAvailableTo(Builder $query, User $user): Builder
    {
        $programId = $user->program_id;
        $yearLevel = $user->currentEnrollment?->year_level;

        return $query
            // open to their program
            ->where(function (Builder $scope) use ($programId) {
                $scope->whereNull('program_scope')->orWhere('program_scope', 'all');

                if ($programId !== null) {
                    $scope->orWhere(fn (Builder $specific) => $specific
                        ->where('program_scope', 'specific')
                        ->whereHas('programs', fn (Builder $programs) => $programs->where('program.id', $programId)));
                }
            })
            // and not limited to year levels, or limited to theirs
            ->where(function (Builder $levels) use ($yearLevel) {
                $levels->whereNull('year_levels')->orWhereJsonLength('year_levels', 0);
                if ($yearLevel !== null) {
                    $levels->orWhereJsonContains('year_levels', $yearLevel);
                }
            });
    }

    /** The folder of this activity's images (poster, venue photo) on the "local" disk; the database keeps only the file names. */
    public function imageDirectory(): string
    {
        return "activities/{$this->id}";
    }

    /** The path on the "local" disk of an image file name of this activity, or null. */
    public function imagePath(?string $filename): ?string
    {
        return $filename ? $this->imageDirectory().'/'.basename($filename) : null;
    }
}
