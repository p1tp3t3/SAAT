<?php

namespace App\Models;

use App\Support\ActivityFiles;
use App\Support\DefaultLocation;
use App\Support\RouteKey;
use App\Support\Sections;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One schedule of a reusable activity (Activity): a time it is held, with its own days, students, place, QR codes and
 * attendance. Its activity has the activity number (ACT-2026-1208-01); it has its own number in it (2026-10-01-02).
 */
class ActivitySchedule extends Model
{
    /** A new one is a schedule of its activity (a new activity unless it is given one); its folder (ActivityFiles). */
    protected static function booted(): void
    {
        static::creating(function (self $activity) {
            if (! $activity->activity_id) {
                $series = new Activity($activity->seriesValues);
                $series->forceFill(array_filter(['created_at' => $activity->created_at, 'updated_at' => $activity->created_at]))->save();
                $activity->series()->associate($series);
            }
            $activity->seriesValues = [];
            $activity->sequence ??= 1 + (int) static::query()->withoutEagerLoads()->where('activity_id', $activity->activity_id)->max('sequence');
        });
        static::created(fn (self $activity) => DB::afterCommit(fn () => ActivityFiles::make($activity)));
        static::saved(function (self $activity) {
            if ($activity->seriesValues !== []) {
                $activity->series->update($activity->seriesValues);
                $activity->seriesValues = [];
            }
            if ($activity->newLevels !== null) {
                $activity->levels()->delete();
                $activity->levels()->createMany(array_map(fn (int $level) => ['year_level' => $level], $activity->newLevels));
                $activity->unsetRelation('levels');
                $activity->newLevels = null;
            }
        });
    }

    /** @var array<string, mixed> its activity's title and organizer, set through it: saved in activities (not here) */
    private array $seriesValues = [];

    /** @var array<int, int>|null the year levels set, until they are saved (activity_schedule_year_level) */
    private ?array $newLevels = null;

    /** Its activity's title (the same for each of its schedules). */
    protected function title(): Attribute
    {
        return $this->ofSeries('title');
    }

    /** Its activity's organizer (the id). */
    protected function organizerId(): Attribute
    {
        return $this->ofSeries('organizer_id');
    }

    /** A value kept in activities: read from there; set here, it makes or changes the activity when this is saved. */
    private function ofSeries(string $column): Attribute
    {
        return Attribute::make(
            get: fn () => $this->seriesValues[$column] ?? $this->series?->{$column},
            set: function ($value) use ($column) {
                $this->seriesValues[$column] = $value;

                return [];
            },
        )->withoutObjectCaching();
    }

    /** The year levels (1-4) it is limited to; none: every year level. */
    protected function yearLevels(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->newLevels ?? $this->levels->pluck('year_level')->map(fn ($level) => (int) $level)->all(),
            set: function (?array $levels) {
                $this->newLevels = collect($levels)->map(fn ($level) => (int) $level)->unique()->sort()->values()->all();

                return [];
            },
        )->withoutObjectCaching();
    }

    /** The rows of its year levels (activity_schedule_year_level). */
    public function levels(): HasMany
    {
        return $this->hasMany(ActivityScheduleYearLevel::class)->orderBy('year_level');
    }

    /** The activity it is a schedule of. */
    public function series(): BelongsTo
    {
        return $this->belongsTo(Activity::class, 'activity_id');
    }

    /** Its activity's activity number: ACT-2026-1208-01. */
    protected function activityNumber(): Attribute
    {
        return Attribute::get(fn () => $this->series?->activity_number);
    }

    /** Its own number in its activity, {first date}-{which schedule it is}: 2026-10-01-02. It follows its first date. */
    protected function scheduleNo(): Attribute
    {
        return Attribute::get(fn () => (($this->allDays ?? $this->days())->first()?->starts_at ?? $this->created_at ?? now())->format('Y-m-d')
            .'-'.str_pad((string) $this->sequence, 2, '0', STR_PAD_LEFT))->withoutObjectCaching();
    }

    /** Its own title in its activity: "Batch 2" (one saved without: "Schedule 2"). */
    protected function scheduleTitle(): Attribute
    {
        return Attribute::get(fn (?string $value) => $value ?: 'Schedule '.$this->sequence);
    }

    /** "ACT-2026-1208-01 / 2026-10-01-02": both, where schedules of different activities are listed. */
    public function fullNumber(): string
    {
        return $this->activity_number.' / '.$this->schedule_no;
    }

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

    /** Of activities in use (not archived): the activity lists, the student pages, check-in. */
    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->whereHas('series', fn (Builder $series) => $series->whereNull('archived_at'));
    }

    /** Its activity is archived: kept for its attendance records (reports, analytics, history), hidden and closed to attendance. */
    public function isArchived(): bool
    {
        return (bool) $this->series?->isArchived();
    }

    /** Every day, on a copy that only has a student's days (narrowedTo). */
    private ?Collection $allDays = null;

    /** Its days come with it (activity_days: its dates and places), the programs it is limited to (activity_schedule_program), and the activity it is a schedule of. */
    protected $with = ['activityDays', 'programs', 'levels', 'series'];

    protected $fillable = [
        'title',
        'schedule_title',
        'description',
        'organizer_id',
        'program_scope',
        'poster',
        'year_levels',
        'activity_id',
    ];

    protected $casts = [
        'sequence' => 'integer',
    ];

    /** Who created its activity. */
    public function organizer(): HasOneThrough
    {
        return $this->hasOneThrough(User::class, Activity::class, 'id', 'id', 'activity_id', 'organizer_id');
    }

    /** Of the activities this organizer created. */
    public function scopeOrganizedBy(Builder $query, int $organizerId): Builder
    {
        return $query->whereHas('series', fn (Builder $series) => $series->where('organizer_id', $organizerId));
    }

    /** The attendance records of its days. */
    public function attendances(): HasManyThrough
    {
        return $this->hasManyThrough(Attendance::class, ActivityDay::class);
    }

    /** The scope given for its students, kept until syncPrograms saves its programs. */
    private ?string $scopeGiven = null;

    /** Who it is for, as the forms and pages name it: all (every program) or specific (its programs: activity_schedule_program). */
    protected function programScope(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->scopeGiven ?? ($this->programs->isNotEmpty() ? 'specific' : 'all'),
            set: function ($value) {
                $this->scopeGiven = $value === 'specific' ? 'specific' : 'all';

                return [];
            },
        );
    }

    /** The days the activity runs, each with its own times (activity_days), first day first. */
    public function activityDays(): HasMany
    {
        return $this->hasMany(ActivityDay::class)->orderBy('starts_at');
    }

    /**
     * The activity's days, first day first.
     *
     * @return Collection<int, ActivityDay>
     */
    public function days(): Collection
    {
        if (! $this->relationLoaded('activityDays')) {
            $this->setRelation('activityDays', $this->exists ? $this->activityDays()->get() : collect());
        }

        return $this->activityDays->sortBy('starts_at')->values();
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
     * The day whose place applies now: the day check-in is for (ActivitySchedule::dayAt), else the first day.
     * The activity's location, latitude, longitude and geofence_radius are this day's.
     */
    public function placeDay(?CarbonInterface $at = null): ?ActivityDay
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
                    'active' => $one->whereHas('activityDays', $days(['active']))
                        ->orWhere(fn (Builder $between) => $between->whereHas('activityDays', $days(['completed']))->whereHas('activityDays', $days(['pending']))),
                    'pending' => $one->whereHas('activityDays', $days(['pending']))->whereDoesntHave('activityDays', $days(['active', 'completed'])),
                    'completed' => $one->whereHas('activityDays', $days(['completed']))->whereDoesntHave('activityDays', $days(['active', 'pending'])),
                    'cancelled' => $one->has('activityDays')->whereDoesntHave('activityDays', $days(['pending', 'active', 'completed'])),
                    default => $one->whereRaw('1 = 0'),
                });
            }
        });
    }

    /** The QR code of the day whose place applies now (each day has its own; see ActivityDay::qr_code). */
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

    /** Its days have different places (or kiosks, which are set with the place). */
    public function hasSeveralPlaces(): bool
    {
        return $this->days()->map(fn (ActivityDay $day) => [$day->location, $day->latitude, $day->longitude, $day->geofence_radius, $day->venue_photo, $day->kiosks->modelKeys()])->unique()->count() > 1;
    }

    /** Ordered by when they start (their first day). */
    public function scopeOrderByStart(Builder $query, string $direction = 'asc'): Builder
    {
        return $query->orderBy(
            ActivityDay::query()->selectRaw('MIN(starts_at)')->whereColumn('activity_days.activity_schedule_id', 'activity_schedules.id'),
            $direction,
        );
    }

    /** With a day starting between $from and $to. */
    public function scopeStartingBetween(Builder $query, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $query->whereHas('activityDays', fn (Builder $days) => $days->whereBetween('starts_at', [$from, $to]));
    }

    /** Started before $at (its first day). */
    public function scopeStartedBefore(Builder $query, CarbonInterface $at): Builder
    {
        return $query->whereHas('activityDays', fn (Builder $days) => $days->where('starts_at', '<', $at));
    }

    /** With a schedule (at least one day). */
    public function scopeScheduled(Builder $query): Builder
    {
        return $query->has('activityDays');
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
        return $this->days()->map(fn (ActivityDay $day) => $day->dateString())->unique()->values()->all();
    }

    /**
     * Its days, each time slot of them (ActivityDay::slot).
     *
     * @return array<int, string>
     */
    public function daySlots(): array
    {
        return $this->days()->map(fn (ActivityDay $day) => $day->slot())->all();
    }

    /** The day (time slot) with this slot ("2026-12-17", "2026-12-17-2"), or null. */
    public function dayOfSlot(?string $slot): ?ActivityDay
    {
        return $this->days()->first(fn (ActivityDay $day) => $day->slot() === $slot);
    }

    /** The time slots of this date, also when narrowed to a student's days. */
    public function sessionsOn(string $date): Collection
    {
        return ($this->allDays ?? $this->days())->filter(fn (ActivityDay $day) => $day->dateString() === $date)->values();
    }

    /** The attendance kiosks it can use: those of its organizer (Kiosk K-7QX4MB...). */
    public function kiosks(): HasManyThrough
    {
        return $this->hasManyThrough(Kiosk::class, Activity::class, 'id', 'organizer_id', 'activity_id', 'organizer_id')->orderBy('kiosks.id');
    }

    /** The kiosk this QR code is shown at (each kiosk has its own code per day), or null (the activity's own code). */
    public function kioskOfCode(?string $code): ?Kiosk
    {
        return $this->kioskCode($code)[0] ?? null;
    }

    /** It takes no more attendance: it is archived or cancelled, or the Time Out of its last day is over. Until it gets a new day. */
    public function attendanceOver(): bool
    {
        return $this->isArchived() || ! $this->days()->contains(fn (ActivityDay $day) => $day->status !== 'cancelled' && $day->closesAt()->gte(now()));
    }

    /** It takes attendance today: its organizer's kiosks are there, and show it. */
    public function isHeldToday(): bool
    {
        return ! $this->isArchived() && $this->days()->contains(fn (ActivityDay $day) => $day->status !== 'cancelled' && $day->date->isToday());
    }

    /** The day (time slot) this QR code is for (the day's own code, or the one a kiosk shows for it), or null. */
    public function dayOfCode(?string $code): ?ActivityDay
    {
        return filled($code)
            ? $this->days()->first(fn (ActivityDay $day) => filled($day->qr_code) && hash_equals((string) $day->qr_code, (string) $code)) ?? $this->kioskCode($code)[1] ?? null
            : null;
    }

    /**
     * The kiosk and the day of a kiosk's QR code: the one it shows now, or one replaced that still works (Kiosk::replacedCode).
     *
     * @return array{0: Kiosk, 1: ActivityDay}|null
     */
    private function kioskCode(?string $code): ?array
    {
        if (blank($code)) {
            return null;
        }
        foreach ($this->kiosks as $kiosk) {
            foreach ($this->days() as $day) {
                if (filled($day->qr_code) && $day->servedBy($kiosk->id) && hash_equals($kiosk->codeFor($day), (string) $code)) {
                    return [$kiosk, $day];
                }
            }
        }

        $replaced = Kiosk::replacedCode($code, auth()->id());
        $replaced = $replaced && $replaced['activity'] === (int) $this->id ? $replaced : null;
        $kiosk = $replaced ? $this->kiosks->find($replaced['kiosk']) : null;
        $day = $replaced ? $this->dayOfSlot($replaced['slot']) : null;

        return $kiosk && $day ? [$kiosk, $day] : null;
    }

    /** @var array{0: ?string, 1: ?string} the period a report counts (countWithin), 'Y-m-d'; null: open */
    private array $countedPeriod = [null, null];

    /** Counts only its days in this period (a report's dates): its ended days are then those in it. For reports, not for saving. */
    public function countWithin(?string $from, ?string $to): self
    {
        $this->countedPeriod = [$from, $to];

        return $this;
    }

    /** The day is held: it is not cancelled, and its activity was not archived before it (an archived activity takes no attendance). */
    public function takesPlace(ActivityDay $day): bool
    {
        $archivedAt = $this->series?->archived_at;

        return $day->status !== 'cancelled' && ($archivedAt === null || $day->starts_at->lt($archivedAt));
    }

    /** How many activities these schedules are of (one held several times counts once). */
    public static function countActivities(Collection $schedules): int
    {
        return $schedules->pluck('activity_id')->unique()->count();
    }

    /** Days that were held and have ended by $at (their attendance is due; see takesPlace). Within the period counted (countWithin). */
    public function endedDays(?CarbonInterface $at = null): Collection
    {
        $at ??= now();
        [$from, $to] = $this->countedPeriod;

        return $this->days()->filter(fn (ActivityDay $day) => $this->takesPlace($day)
            && $day->ends_at->lte($at)
            && ($from === null || $day->dateString() >= $from)
            && ($to === null || $day->dateString() <= $to))->values();
    }

    /**
     * The day a check-in at $at is for: the latest day whose check-in has opened (ActivityDay::opensAt).
     * Before then, null. After a day ends, it stays that day (Time Out) until the next day opens.
     */
    public function dayAt(CarbonInterface $at): ?ActivityDay
    {
        return $this->days()->filter(fn (ActivityDay $day) => $day->opensAt()->lte($at))->last();
    }

    /** The day's place among the activity's dates (1 for the first; the same for every time slot of a date), also when narrowed to a student's days. */
    public function dayNumber(ActivityDay $day): int
    {
        $index = ($this->allDays ?? $this->days())->map->dateString()->unique()->values()->search($day->dateString());

        return ($index === false ? 0 : $index) + 1;
    }

    /**
     * "Day 2"; for a date with several time slots "Day 2 Morning" and "Day 2 Afternoon" (one before noon and one after),
     * else "Day 2 Session 1", ... in the order of their times. Without the "Day 2" when the activity is held on one date.
     */
    public function dayName(ActivityDay $day): string
    {
        $number = 'Day '.$this->dayNumber($day);
        $sessions = $this->sessionsOn($day->dateString());
        if ($sessions->count() < 2) {
            return $number;
        }

        $halves = $sessions->count() === 2 && $sessions[0]->starts_at->hour < 12 && $sessions[1]->starts_at->hour >= 12;
        $index = $sessions->search(fn (ActivityDay $item) => $item->slot() === $day->slot());
        $session = $halves ? ['Morning', 'Afternoon'][$index] : 'Session '.($index + 1);

        return ($this->allDays ?? $this->days())->map->dateString()->unique()->count() > 1 ? "{$number} {$session}" : $session;
    }

    /** "Day 2 (Dec 03)", "Day 2 Morning (Dec 03)" for activities of several days or time slots, else null. */
    public function dayLabel(ActivityDay $day): ?string
    {
        return $this->days()->count() < 2 ? null : $this->dayName($day).' ('.$day->date->format('M d').')';
    }

    /**
     * Replaces the schedule with these days: [date, session (1 by default), starts_at, ends_at, registration_minutes] and the day's place (location,
     * venue_photo, latitude, longitude, geofence_radius). A day without a pin gets the campus. A day (date and session) it already
     * had is kept, with its attendance, QR code (QR codes already printed keep working) and status; a new day gets a new code
     * and is pending; a day left out is removed. A day with its own students has program_scope (all | specific), program_ids
     * and year_levels. kiosk_ids: the kiosks that take its attendance (none: all of the organizer's; left out: as they were).
     *
     * @param  array<int, array<string, mixed>>  $days
     */
    public function syncSchedule(array $days): void
    {
        $days = collect($days)->sortBy('starts_at')->values();
        if ($days->isEmpty()) {
            return;
        }

        $previous = $this->activityDays()->get()->keyBy(fn (ActivityDay $day) => $day->slot());
        $slots = $days->map(fn (array $day) => ActivityDay::slotOf($day['date'], $day['session'] ?? null));
        $this->activityDays()->whereKey($previous->reject(fn (ActivityDay $day) => $slots->contains($day->slot()))->modelKeys())->delete();

        foreach ($days as $index => $day) {
            $before = $previous->get($slots[$index]);
            $values = [
                // (what a day left out has)
                'location' => null, 'venue_photo' => null, 'program_scope' => null, 'session' => 1,
                ...Arr::except($day, ['program_ids', 'year_levels', 'section_ids', 'kiosk_ids']),
                'qr_code' => $day['qr_code'] ?? $before?->qr_code ?? ActivityDay::newQrCode(),
                'status' => $day['status'] ?? $before?->status ?? 'pending',
                'registration_minutes' => $day['registration_minutes'] ?? $before?->registration_minutes ?? ActivityDay::DEFAULT_REGISTRATION_MINUTES,
                'latitude' => $day['latitude'] ?? DefaultLocation::latitude(),
                'longitude' => $day['longitude'] ?? DefaultLocation::longitude(),
                'geofence_radius' => $day['geofence_radius'] ?? config('geofence.default_radius_meters', 100),
            ];
            if ($before) {
                $before->fill($values);
                // its "starts soon" notifications are sent again for its new time
                if ($before->isDirty('starts_at')) {
                    $before->reminded_at = null;
                }
                $before->save();
            }
            $saved = $before ?? $this->activityDays()->create($values);
            $saved->kiosks()->sync($day['kiosk_ids'] ?? $before?->kiosks->modelKeys() ?? []);
            $saved->syncAudience($day['program_ids'] ?? [], $day['year_levels'] ?? [], $day['section_ids'] ?? []);
        }

        $this->unsetRelation('activityDays');
        // its number, and so its folder's name, follows its first date
        DB::afterCommit(fn () => ActivityFiles::rename($this));
    }

    /** The programs the activity is limited to (none: it is open to all programs). */
    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'activity_schedule_program')->withTimestamps()->orderBy('abbreviation');
    }

    /** The sections the activity is limited to (activity_schedule_section; see App\Support\Sections). */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(ProgramSection::class, 'activity_schedule_section')->orderBy('year_level')->orderBy('name');
    }

    /**
     * Saves the sections the activity is limited to (already kept to its programs and year levels: Sections::keep).
     *
     * @param  array<int, int>  $sectionIds
     */
    public function syncSections(array $sectionIds): void
    {
        $this->sections()->sync(array_values(array_unique(array_map('intval', $sectionIds))));
        $this->unsetRelation('sections');
    }

    /** Its days have their own students (else every day is for the activity's). */
    public function hasSeparateAudiences(): bool
    {
        return $this->days()->contains(fn (ActivityDay $day) => $day->hasOwnAudience());
    }

    /**
     * Who a day is for: its own students, or the activity's. program_ids: the programs (only for the scope
     * "specific"); year_levels: none = every year level; sections: the sections it is limited to (Sections).
     *
     * @return array{scope: string, program_ids: array<int, int>, year_levels: array<int, int>, sections: array<int, array>}
     */
    public function audienceOf(ActivityDay $day): array
    {
        if (! $day->hasOwnAudience()) {
            return $this->sharedAudience();
        }

        return [
            'scope' => $day->program_scope,
            'program_ids' => $day->program_scope === 'specific' ? $day->programs->pluck('id')->map(fn ($id) => (int) $id)->values()->all() : [],
            'year_levels' => $day->yearLevels->pluck('year_level')->values()->all(),
            'sections' => $day->sections->map->row()->values()->all(),
        ];
    }

    /** The students set for the whole activity. */
    private function sharedAudience(): array
    {
        $scope = $this->program_scope;

        return [
            'scope' => $scope,
            'program_ids' => $scope === 'specific' ? $this->programs->pluck('id')->map(fn ($id) => (int) $id)->values()->all() : [],
            'year_levels' => $this->year_levels,
            'sections' => $this->sections->map->row()->values()->all(),
        ];
    }

    /**
     * Who the activity is for as a whole: its students, or everyone its days are for when each day has its own
     * (worked out from the days, never saved).
     *
     * @return array{scope: string, program_ids: array<int, int>, year_levels: array<int, int>, sections: array<int, array>}
     */
    public function audience(): array
    {
        if (! $this->hasSeparateAudiences()) {
            return $this->sharedAudience();
        }

        $audiences = $this->days()->map(fn (ActivityDay $day) => $this->audienceOf($day));
        $everyProgram = $audiences->contains('scope', 'all');
        $everyLevel = $audiences->contains(fn (array $audience) => $audience['year_levels'] === []);

        // a section counts only when no day takes all of its program and year level
        $whole = fn (array $section) => $audiences->contains(fn (array $audience) => ($audience['scope'] !== 'specific' || in_array($section['program_id'], $audience['program_ids'], true))
            && ($audience['year_levels'] === [] || in_array($section['year_level'], $audience['year_levels'], true))
            && Sections::of($audience['sections'], $section['program_id'], $section['year_level']) === []);

        return [
            'scope' => $everyProgram ? 'all' : 'specific',
            'program_ids' => $everyProgram ? [] : $audiences->pluck('program_ids')->flatten()->unique()->values()->all(),
            'year_levels' => $everyLevel ? [] : $audiences->pluck('year_levels')->flatten()->unique()->sort()->values()->all(),
            'sections' => $audiences->pluck('sections')->flatten(1)->unique('id')->reject($whole)->sortBy([['year_level', 'asc'], ['name', 'asc']])->values()->all(),
        ];
    }

    /**
     * The programs of the activity's audience, or of a day's (none when it is open to every program).
     *
     * @return Collection<int, Program>
     */
    public function audiencePrograms(?ActivityDay $day = null): Collection
    {
        $audience = $day ? $this->audienceOf($day) : $this->audience();

        return $this->programs->concat($this->days()->flatMap(fn (ActivityDay $item) => $item->programs))
            ->unique('id')
            ->whereIn('id', $audience['program_ids'])
            ->sortBy('abbreviation')
            ->values();
    }

    /**
     * "BSIT, BSN · 1st Year, 2nd Year", "Every program · every year level", with its sections ("· Sections BSIT 1-A, 1-B"):
     * who the activity, or one of its days, is for.
     */
    public function audienceLabel(?ActivityDay $day = null): string
    {
        $audience = $day ? $this->audienceOf($day) : $this->audience();
        $levels = collect($audience['year_levels'])->map(fn (int $level) => Enrollment::yearLevelLabel($level));
        $sections = Sections::label($audience['sections']);

        return ($audience['scope'] === 'specific' ? $this->audiencePrograms($day)->pluck('abbreviation')->implode(', ') : 'Every program')
            .' · '.($levels->isEmpty() ? 'every year level' : $levels->implode(', '))
            .($sections !== '' ? ' · Sections '.$sections : '');
    }

    /**
     * Program ids this activity is limited to (empty when it is open to all programs).
     */
    public function programIds(): array
    {
        return $this->audience()['program_ids'];
    }

    /**
     * Year levels (1-4) of its whole audience, its days' own included (empty = every year level).
     */
    public function audienceLevels(): array
    {
        return $this->audience()['year_levels'];
    }

    /**
     * Saves the programs the activity is limited to (activity_schedule_program); none unless its program_scope is specific.
     *
     * @param  array<int, int|string>  $programIds
     */
    public function syncPrograms(array $programIds): void
    {
        $this->programs()->sync($this->program_scope === 'specific' ? array_values(array_unique(array_map('intval', $programIds))) : []);
        $this->scopeGiven = null;
        $this->unsetRelation('programs');
    }

    /**
     * The user is in an audience: a student on the date, of one of its programs (or it is for all) and year levels then,
     * and of its sections when it has some for their program and year level (User::standingIn: a past day keeps its
     * students when students join, move up, change programs or sections).
     */
    private function includes(array $audience, User $user, string $date): bool
    {
        $standing = $user->standingIn(Semester::idOn($date));

        return $standing !== null
            && ($audience['scope'] !== 'specific' || in_array($standing['program_id'], $audience['program_ids'], true))
            && ($audience['year_levels'] === [] || in_array($standing['year_level'], $audience['year_levels'], true))
            && Sections::admits($audience['sections'] ?? [], $standing);
    }

    /**
     * The user can attend when the activity is open to their program (all programs, or one of its specific ones)
     * and, when it is limited to year levels, to their year level, on at least one of
     * its days (as they were in that day's semester).
     */
    public function isEligibleFor(User $user): bool
    {
        return $this->days()->isNotEmpty()
            ? $this->days()->contains(fn (ActivityDay $day) => $this->isEligibleOn($user, $day))
            : $this->includes($this->sharedAudience(), $user, now()->toDateString());
    }

    /** The user can attend this day. */
    public function isEligibleOn(User $user, ActivityDay $day): bool
    {
        return $this->includes($this->audienceOf($day), $user, $day->dateString());
    }

    /** The user is one of the students of this day (its slot); one the activity does not have: of the activity. */
    public function expects(User $user, ?string $slot): bool
    {
        $day = $this->dayOfSlot($slot);

        return $day ? $this->isEligibleOn($user, $day) : $this->isEligibleFor($user);
    }

    /** The ended days (see endedDays) the user was expected on. */
    public function endedDaysFor(User $user, ?CarbonInterface $at = null): Collection
    {
        return $this->endedDays($at)->filter(fn (ActivityDay $day) => $this->isEligibleOn($user, $day))->values();
    }

    /**
     * The activity as it is for this student: only the days they can attend, so its dates, place and status are those
     * days'. The activity itself when every day has the same students. For showing, not for saving.
     */
    public function narrowedTo(User $user): self
    {
        if (! $this->hasSeparateAudiences()) {
            return $this;
        }

        $narrowed = clone $this;
        $narrowed->allDays = $this->days();
        $narrowed->setRelation('activityDays', $this->activityDays->filter(fn (ActivityDay $day) => $this->isEligibleOn($user, $day))->values());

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
     * one of them (or, when each day has its own students, with such a day).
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
        // their program and year level in each semester, with the dates it stands for
        $periods = collect(Semester::periods())
            ->map(fn (array $period) => [...$period, 'standing' => $user->standingIn($period['id'])])
            ->whereNotNull('standing');
        $within = fn (Builder $days, array $period) => $days
            ->when($period['from'], fn (Builder $query, string $from) => $query->whereDate('date', '>=', $from))
            ->when($period['to'], fn (Builder $query, string $to) => $query->whereDate('date', '<=', $to));

        return $query->where(function (Builder $any) use ($periods, $within) {
            // a student in none of them: no activities
            $any->whereRaw('1 = 0');

            foreach ($periods as $period) {
                ['program_id' => $programId, 'year_level' => $level, 'section_id' => $section] = $period['standing'];
                // none of its sections for their program and year level, or their own one
                $inSections = fn (Builder $query) => $query->when($level !== null && $programId !== null, fn (Builder $known) => $known->where(fn (Builder $sections) => $sections
                    ->whereDoesntHave('sections', fn (Builder $theirs) => $theirs->where('program_id', $programId)->where('year_level', $level))
                    ->when($section !== null, fn (Builder $own) => $own->orWhereHas('sections', fn (Builder $theirs) => $theirs->where('program_sections.id', $section)))));

                // the activity's students, for its days without their own (one without a schedule: as they are now)
                $any->orWhere(fn (Builder $activity) => $this->whereOpenToPrograms($activity, array_filter([$programId]))
                    ->tap($inSections)
                    ->where(fn (Builder $levels) => $levels->whereDoesntHave('levels')
                        ->when($level !== null, fn (Builder $own) => $own->orWhereHas('levels', fn (Builder $years) => $years->where('year_level', $level))))
                    ->where(fn (Builder $days) => $days
                        ->whereHas('activityDays', fn (Builder $day) => $within($day->where('own_audience', false), $period))
                        ->when($period['to'] === null, fn (Builder $none) => $none->orDoesntHave('activityDays'))));

                // a day with its own
                $any->orWhereHas('activityDays', fn (Builder $day) => $this->whereOpenToPrograms($within($day->where('own_audience', true), $period), array_filter([$programId]))
                    ->tap($inSections)
                    ->where(fn (Builder $levels) => $levels->whereDoesntHave('yearLevels')
                        ->when($level !== null, fn (Builder $own) => $own->orWhereHas('yearLevels', fn (Builder $years) => $years->where('year_level', $level)))));
            }
        });
    }

    /** Activities whose own students match $audience (used by the days without their own), or with a day whose own students do. */
    private function whereAudience(Builder $query, callable $audience): Builder
    {
        return $query->where(fn (Builder $any) => $any
            ->where(fn (Builder $shared) => $audience($shared)
                ->where(fn (Builder $uses) => $uses->doesntHave('activityDays')->orWhereHas('activityDays', fn (Builder $days) => $days->where('own_audience', false))))
            ->orWhereHas('activityDays', fn (Builder $days) => $audience($days->where('own_audience', true))));
    }

    /** Activities, or days, open to all programs or to one of these. */
    private function whereOpenToPrograms(Builder $query, array $programIds): Builder
    {
        return $query->where(function (Builder $scope) use ($programIds) {
            $scope->doesntHave('programs');

            if ($programIds !== []) {
                $scope->orWhereHas('programs', fn (Builder $programs) => $programs->whereIn('program.id', array_map('intval', $programIds)));
            }
        });
    }

    /** The path on the "local" disk of an image file name of this activity (poster, venue photo), or null. */
    public function imagePath(?string $filename): ?string
    {
        return $filename ? ActivityFiles::pic($this, $filename) : null;
    }
}
