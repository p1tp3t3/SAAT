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
use Illuminate\Support\Arr;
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

    /** Registration (Time In) opens this many minutes before the start: the choices in the activity form. */
    public const REGISTRATION_MINUTES = [15, 30];

    public const DEFAULT_REGISTRATION_MINUTES = 30;

    protected $attributes = [
        'program_scope' => 'all',
    ];

    /** Every day, on a copy that only has a student's days (narrowedTo). */
    private ?Collection $allDays = null;

    /** Its days come with it (activity_schedules: its dates and places), and the programs it is limited to (activity_program). */
    protected $with = ['schedules', 'programs'];

    protected $fillable = [
        'title',
        'description',
        'organizer_id',
        'program_scope',
        'poster',
        'year_levels',
        'registration_minutes',
        'archived_at',
    ];

    protected $casts = [
        'archived_at' => 'datetime',
        'year_levels' => 'array',
        'registration_minutes' => 'integer',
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
        return Attribute::get(fn () => $this->days()->first()?->starts_at)->withoutObjectCaching();
    }

    /** When it ends: its last day's end (null without a schedule). */
    protected function endDate(): Attribute
    {
        return Attribute::get(fn () => $this->days()->max('ends_at'))->withoutObjectCaching();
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

    /** How many days the activity runs, each time slot counted (each is a separate attendance; its dates: dayDates). */
    public function dayCount(): int
    {
        return max(1, $this->days()->count());
    }

    /**
     * Its dates as 'Y-m-d' strings (a date with several time slots once).
     *
     * @return array<int, string>
     */
    public function dayDates(): array
    {
        return $this->days()->map(fn (ActivitySchedule $day) => $day->dateString())->unique()->values()->all();
    }

    /**
     * Its days, each time slot of them (ActivitySchedule::slot).
     *
     * @return array<int, string>
     */
    public function daySlots(): array
    {
        return $this->days()->map(fn (ActivitySchedule $day) => $day->slot())->all();
    }

    /** The day (time slot) with this slot ("2026-12-17", "2026-12-17-2"), or null. */
    public function dayOfSlot(?string $slot): ?ActivitySchedule
    {
        return $this->days()->first(fn (ActivitySchedule $day) => $day->slot() === $slot);
    }

    /** The time slots of this date, also when narrowed to a student's days. */
    public function sessionsOn(string $date): Collection
    {
        return ($this->allDays ?? $this->days())->filter(fn (ActivitySchedule $day) => $day->dateString() === $date)->values();
    }

    /** The day (time slot) this QR code is for, or null. */
    public function dayOfCode(?string $code): ?ActivitySchedule
    {
        return filled($code)
            ? $this->days()->first(fn (ActivitySchedule $day) => filled($day->qr_code) && hash_equals((string) $day->qr_code, (string) $code))
            : null;
    }

    /** Days that have ended by $at (their attendance is due); cancelled days are not held. */
    public function endedDays(?CarbonInterface $at = null): Collection
    {
        $at ??= now();

        return $this->days()->filter(fn (ActivitySchedule $day) => $day->status !== 'cancelled' && $day->ends_at->lte($at))->values();
    }

    /**
     * The day a check-in at $at is for: the latest day whose check-in has opened (opensAt).
     * Before then, null. After a day ends, it stays that day (Time Out) until the next day opens.
     */
    public function dayAt(CarbonInterface $at): ?ActivitySchedule
    {
        return $this->days()->filter(fn (ActivitySchedule $day) => $this->opensAt($day)->lte($at))->last();
    }

    /** How many minutes before each start registration (Time In) opens. */
    public function registrationMinutes(): int
    {
        return $this->registration_minutes ?? self::DEFAULT_REGISTRATION_MINUTES;
    }

    /** When registration (Time In) opens for a day of the activity. */
    public function opensAt(ActivitySchedule $day): CarbonInterface
    {
        return $day->opensAt($this->registrationMinutes());
    }

    /** The day's place among the activity's dates (1 for the first; the same for every time slot of a date), also when narrowed to a student's days. */
    public function dayNumber(ActivitySchedule $day): int
    {
        $index = ($this->allDays ?? $this->days())->map->dateString()->unique()->values()->search($day->dateString());

        return ($index === false ? 0 : $index) + 1;
    }

    /**
     * "Day 2"; for a date with several time slots "Day 2 Morning" and "Day 2 Afternoon" (one before noon and one after),
     * else "Day 2 Session 1", ... in the order of their times. Without the "Day 2" when the activity is held on one date.
     */
    public function dayName(ActivitySchedule $day): string
    {
        $number = 'Day '.$this->dayNumber($day);
        $sessions = $this->sessionsOn($day->dateString());
        if ($sessions->count() < 2) {
            return $number;
        }

        $halves = $sessions->count() === 2 && $sessions[0]->starts_at->hour < 12 && $sessions[1]->starts_at->hour >= 12;
        $index = $sessions->search(fn (ActivitySchedule $item) => $item->slot() === $day->slot());
        $session = $halves ? ['Morning', 'Afternoon'][$index] : 'Session '.($index + 1);

        return ($this->allDays ?? $this->days())->map->dateString()->unique()->count() > 1 ? "{$number} {$session}" : $session;
    }

    /** "Day 2 (Dec 03)", "Day 2 Morning (Dec 03)" for activities of several days or time slots, else null. */
    public function dayLabel(ActivitySchedule $day): ?string
    {
        return $this->days()->count() < 2 ? null : $this->dayName($day).' ('.$day->date->format('M d').')';
    }

    /**
     * Replaces the schedule with these days: [date, session (1 by default), starts_at, ends_at] and the day's place (location,
     * venue_photo, latitude, longitude, geofence_radius). A day without a pin gets the campus. Each day keeps
     * its QR code (QR codes already printed keep working) and status; a new day gets a new code and is pending.
     * A day with its own participants has program_scope (all | specific), program_ids and year_levels.
     *
     * @param  array<int, array<string, mixed>>  $days
     */
    public function syncSchedule(array $days): void
    {
        $days = collect($days)->sortBy('starts_at')->values();
        if ($days->isEmpty()) {
            return;
        }

        $previous = $this->schedules()->get()->keyBy(fn (ActivitySchedule $day) => $day->slot());

        $this->schedules()->delete();
        foreach ($days as $day) {
            $before = $previous->get(ActivitySchedule::slotOf($day['date'], $day['session'] ?? null));
            $saved = $this->schedules()->create([
                ...Arr::except($day, ['program_ids', 'year_levels']),
                'qr_code' => $day['qr_code'] ?? $before?->qr_code ?? ActivitySchedule::newQrCode(),
                'status' => $day['status'] ?? $before?->status ?? 'pending',
                'latitude' => $day['latitude'] ?? config('geofence.default_latitude'),
                'longitude' => $day['longitude'] ?? config('geofence.default_longitude'),
                'geofence_radius' => $day['geofence_radius'] ?? config('geofence.default_radius_meters', 100),
            ]);
            if ($saved->hasOwnAudience()) {
                $saved->syncAudience($day['program_ids'] ?? [], $day['year_levels'] ?? []);
            }
        }

        $this->unsetRelation('schedules');
    }

    /** The programs the activity is limited to (program_scope = specific; none when it is open to all programs). */
    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'activity_program')->withTimestamps()->orderBy('abbreviation');
    }

    /** Its days have their own participants (else every day is for the activity's). */
    public function hasSeparateAudiences(): bool
    {
        return $this->days()->contains(fn (ActivitySchedule $day) => $day->hasOwnAudience());
    }

    /**
     * Who a day is for: its own participants, or the activity's. program_ids: the programs (only for the scope
     * "specific"); year_levels: none = every year level.
     *
     * @return array{scope: string, program_ids: array<int, int>, year_levels: array<int, int>}
     */
    public function audienceOf(ActivitySchedule $day): array
    {
        if (! $day->hasOwnAudience()) {
            return $this->sharedAudience();
        }

        return [
            'scope' => $day->program_scope,
            'program_ids' => $day->program_scope === 'specific' ? $day->programs->pluck('id')->map(fn ($id) => (int) $id)->values()->all() : [],
            'year_levels' => $day->yearLevels->pluck('year_level')->values()->all(),
        ];
    }

    /** The participants set for the whole activity. */
    private function sharedAudience(): array
    {
        $scope = $this->program_scope ?? 'all';

        return [
            'scope' => $scope,
            'program_ids' => $scope === 'specific' ? $this->programs->pluck('id')->map(fn ($id) => (int) $id)->values()->all() : [],
            'year_levels' => array_values(array_map('intval', $this->year_levels ?? [])),
        ];
    }

    /**
     * Who the activity is for as a whole: its participants, or everyone its days are for when each day has its own
     * (worked out from the days, never saved).
     *
     * @return array{scope: string, program_ids: array<int, int>, year_levels: array<int, int>}
     */
    public function audience(): array
    {
        if (! $this->hasSeparateAudiences()) {
            return $this->sharedAudience();
        }

        $audiences = $this->days()->map(fn (ActivitySchedule $day) => $this->audienceOf($day));
        $everyProgram = $audiences->contains('scope', 'all');
        $everyLevel = $audiences->contains(fn (array $audience) => $audience['year_levels'] === []);

        return [
            'scope' => $everyProgram ? 'all' : 'specific',
            'program_ids' => $everyProgram ? [] : $audiences->pluck('program_ids')->flatten()->unique()->values()->all(),
            'year_levels' => $everyLevel ? [] : $audiences->pluck('year_levels')->flatten()->unique()->sort()->values()->all(),
        ];
    }

    /**
     * The programs of the activity's audience, or of a day's (none when it is open to every program).
     *
     * @return Collection<int, Program>
     */
    public function audiencePrograms(?ActivitySchedule $day = null): Collection
    {
        $audience = $day ? $this->audienceOf($day) : $this->audience();

        return $this->programs->concat($this->days()->flatMap(fn (ActivitySchedule $item) => $item->programs))
            ->unique('id')
            ->whereIn('id', $audience['program_ids'])
            ->sortBy('abbreviation')
            ->values();
    }

    /** "BSIT, BSN · 1st Year, 2nd Year", "Every program · every year level": who the activity, or one of its days, is for. */
    public function audienceLabel(?ActivitySchedule $day = null): string
    {
        $audience = $day ? $this->audienceOf($day) : $this->audience();
        $levels = collect($audience['year_levels'])->map(fn (int $level) => Enrollment::yearLevelLabel($level));

        return ($audience['scope'] === 'specific' ? $this->audiencePrograms($day)->pluck('abbreviation')->implode(', ') : 'Every program')
            .' · '.($levels->isEmpty() ? 'every year level' : $levels->implode(', '));
    }

    /**
     * Program ids this activity is limited to (empty when it is open to all programs).
     */
    public function programIds(): array
    {
        return $this->audience()['program_ids'];
    }

    /**
     * Year levels (1-4) the activity is limited to, for all programs or for its specific ones (empty = every year level).
     */
    public function yearLevels(): array
    {
        return $this->audience()['year_levels'];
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

    /** The user is in an audience: of one of its programs (or it is for all), and of one of its year levels this semester. */
    private function includes(array $audience, User $user): bool
    {
        if ($audience['scope'] === 'specific' && ($user->program_id === null || ! in_array($user->program_id, $audience['program_ids'], true))) {
            return false;
        }

        return $audience['year_levels'] === [] || in_array($user->currentEnrollment?->year_level, $audience['year_levels'], true);
    }

    /**
     * The user can attend when the activity is open to their program (all programs, or one of its specific ones)
     * and, when it is limited to year levels, to their year level (from their enrollment in the current semester).
     * When each day has its own participants: when they can attend at least one day.
     */
    public function isEligibleFor(User $user): bool
    {
        return $this->hasSeparateAudiences()
            ? $this->days()->contains(fn (ActivitySchedule $day) => $this->isEligibleOn($user, $day))
            : $this->includes($this->sharedAudience(), $user);
    }

    /** The user can attend this day. */
    public function isEligibleOn(User $user, ActivitySchedule $day): bool
    {
        return $this->includes($this->audienceOf($day), $user);
    }

    /** The user is one of the participants of this day (its slot); one the activity does not have: of the activity. */
    public function expects(User $user, ?string $slot): bool
    {
        $day = $this->hasSeparateAudiences() ? $this->dayOfSlot($slot) : null;

        return $day ? $this->isEligibleOn($user, $day) : $this->isEligibleFor($user);
    }

    /** The ended days (see endedDays) the user was expected on. */
    public function endedDaysFor(User $user, ?CarbonInterface $at = null): Collection
    {
        return $this->endedDays($at)->filter(fn (ActivitySchedule $day) => $this->isEligibleOn($user, $day))->values();
    }

    /**
     * The activity as it is for this student: only the days they can attend, so its dates, place and status are those
     * days'. The activity itself when every day has the same participants. For showing, not for saving.
     */
    public function narrowedTo(User $user): self
    {
        if (! $this->hasSeparateAudiences()) {
            return $this;
        }

        $narrowed = clone $this;
        $narrowed->allDays = $this->days();
        $narrowed->setRelation('schedules', $this->schedules->filter(fn (ActivitySchedule $day) => $this->isEligibleOn($user, $day))->values());

        return $narrowed;
    }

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

    /**
     * Activities the students of any of these programs can attend: open to all programs, or to specific ones including
     * one of them (or, when each day has its own participants, with such a day).
     *
     * @param  array<int, int>  $programIds
     */
    public function scopeForPrograms(Builder $query, array $programIds): Builder
    {
        return $this->whereAudience($query, fn (Builder $audience) => $this->whereOpenToPrograms($audience, $programIds));
    }

    /** Activities the user can attend (see isEligibleFor). */
    public function scopeAvailableTo(Builder $query, User $user): Builder
    {
        $programIds = array_filter([$user->program_id]);
        $yearLevel = $user->currentEnrollment?->year_level;

        return $this->whereAudience(
            $query,
            // open to their program, and not limited to year levels or limited to theirs
            fn (Builder $activity) => $this->whereOpenToPrograms($activity, $programIds)->where(function (Builder $levels) use ($yearLevel) {
                $levels->whereNull('year_levels')->orWhereJsonLength('year_levels', 0);
                if ($yearLevel !== null) {
                    $levels->orWhereJsonContains('year_levels', $yearLevel);
                }
            }),
            fn (Builder $day) => $this->whereOpenToPrograms($day, $programIds)->where(function (Builder $levels) use ($yearLevel) {
                $levels->whereDoesntHave('yearLevels');
                if ($yearLevel !== null) {
                    $levels->orWhereHas('yearLevels', fn (Builder $own) => $own->where('year_level', $yearLevel));
                }
            }),
        );
    }

    /**
     * Activities whose own participants match ($activity; used by the days without their own), or with a day whose own
     * participants match ($day; the same conditions when left out).
     */
    private function whereAudience(Builder $query, callable $activity, ?callable $day = null): Builder
    {
        return $query->where(fn (Builder $any) => $any
            ->where(fn (Builder $shared) => $activity($shared)
                ->where(fn (Builder $uses) => $uses->doesntHave('schedules')->orWhereHas('schedules', fn (Builder $days) => $days->whereNull('program_scope'))))
            ->orWhereHas('schedules', fn (Builder $days) => ($day ?? $activity)($days->whereNotNull('program_scope'))));
    }

    /** Activities, or days, open to all programs or to one of these. */
    private function whereOpenToPrograms(Builder $query, array $programIds): Builder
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
