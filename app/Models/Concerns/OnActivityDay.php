<?php

namespace App\Models\Concerns;

use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * A record of a student on one day (time slot) of an activity: it keeps the day (activity_day_id) only. Its activity,
 * date and session are the day's (activity_schedule_id, attendance_date, session); a new one can be given those instead
 * of the day (no date: the activity's first day), and is saved with that day.
 */
trait OnActivityDay
{
    /** The activity, date and session given for a record not saved with them yet. */
    private array $slotGiven = [];

    public static function bootOnActivityDay(): void
    {
        static::saving(function (self $record) {
            if ($record->slotGiven !== []) {
                $record->activity_day_id = $record->dayOfGivenSlot()->id;
                $record->slotGiven = [];
            }
        });
    }

    public function initializeOnActivityDay(): void
    {
        $this->mergeFillable(['activity_day_id', 'activity_schedule_id', 'attendance_date', 'session']);
        $this->with = array_values(array_unique([...$this->with, 'day']));
    }

    /** The day (time slot) of the activity it is for. */
    public function day(): BelongsTo
    {
        return $this->belongsTo(ActivityDay::class, 'activity_day_id')->without(['programs', 'yearLevels', 'kiosks']);
    }

    /** The schedule of the activity it is for (its day's). */
    public function activity(): HasOneThrough
    {
        return $this->hasOneThrough(ActivitySchedule::class, ActivityDay::class, 'id', 'id', 'activity_day_id', 'activity_schedule_id');
    }

    /** Of these activities (schedules): one (or its id), several, or a query of their ids. */
    public function scopeForActivity(Builder $query, mixed $activities): Builder
    {
        if (! $activities instanceof Builder && ! $activities instanceof QueryBuilder && ! $activities instanceof Relation) {
            $activities = collect($activities instanceof Model ? [$activities] : (is_iterable($activities) ? $activities : [$activities]))
                ->map(fn ($activity) => $activity instanceof Model ? $activity->getKey() : (int) $activity)->all();
        }

        return $query->whereIn($query->qualifyColumn('activity_day_id'), ActivityDay::query()->withoutEagerLoads()->select('id')->whereIn('activity_schedule_id', $activities));
    }

    /** On this date of the activity (any of its sessions). */
    public function scopeOnDate(Builder $query, \DateTimeInterface|string $date): Builder
    {
        return $query->whereIn($query->qualifyColumn('activity_day_id'), ActivityDay::query()->withoutEagerLoads()->select('id')->whereDate('date', $date));
    }

    protected function activityScheduleId(): Attribute
    {
        return Attribute::make(
            get: fn () => array_key_exists('activity_schedule_id', $this->slotGiven) ? $this->slotGiven['activity_schedule_id'] : $this->day?->activity_schedule_id,
            set: fn ($value) => $this->giveSlot('activity_schedule_id', $value === null ? null : (int) $value),
        );
    }

    protected function attendanceDate(): Attribute
    {
        return Attribute::make(
            get: fn () => array_key_exists('attendance_date', $this->slotGiven)
                ? ($this->slotGiven['attendance_date'] === null ? null : Carbon::parse($this->slotGiven['attendance_date'])->startOfDay())
                : $this->day?->date?->copy(),
            set: fn ($value) => $this->giveSlot('attendance_date', $value === null ? null : Carbon::parse($value)->toDateString()),
        )->withoutObjectCaching();
    }

    protected function session(): Attribute
    {
        return Attribute::make(
            get: fn () => array_key_exists('session', $this->slotGiven) ? $this->slotGiven['session'] : ($this->day?->session ?? 1),
            set: fn ($value) => $this->giveSlot('session', max(1, (int) $value)),
        );
    }

    private function giveSlot(string $key, mixed $value): array
    {
        $this->slotGiven[$key] = $value;

        return [];
    }

    /** The day of the activity, date and session given (the ones not given: as they are). */
    private function dayOfGivenSlot(): ActivityDay
    {
        $activityId = $this->slotGiven['activity_schedule_id'] ?? $this->day?->activity_schedule_id;
        $date = array_key_exists('attendance_date', $this->slotGiven) ? $this->slotGiven['attendance_date'] : $this->day?->dateString();
        $session = $this->slotGiven['session'] ?? ($date === null ? null : $this->day?->session) ?? 1;

        $day = ActivityDay::query()->withoutEagerLoads()->where('activity_schedule_id', $activityId)
            ->when($date !== null, fn (Builder $days) => $days->whereDate('date', $date)->where('session', $session), fn (Builder $days) => $days->orderBy('starts_at'))
            ->firstOrFail();
        $this->setRelation('day', $day);

        return $day;
    }
}
