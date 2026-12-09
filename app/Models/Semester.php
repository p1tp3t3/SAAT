<?php

namespace App\Models;

use App\Services\SchoolYearService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A semester of a school year (school_year_id): 1st or 2nd semester.
 * The current semester is the one whose start and end dates include today; during a break (between semesters
 * or school years) it is the next one to start, so enrollment keeps working.
 */
class Semester extends Model
{
    public const TERMS = [
        'first' => '1st Semester',
        'second' => '2nd Semester',
    ];

    protected $fillable = ['school_year_id', 'term', 'start_date', 'end_date'];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** Semesters whose dates include today (see current() for breaks). */
    public function scopeCurrent(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today);
    }

    /**
     * The semester covering today, or during a break the next one to start.
     * The next school year is created first when needed.
     */
    public static function current(): ?self
    {
        app(SchoolYearService::class)->ensureCurrent();

        return static::query()->current()->with('schoolYear')->orderBy('start_date')->first()
            ?? static::query()->whereDate('start_date', '>', now()->toDateString())->with('schoolYear')->orderBy('start_date')->first();
    }

    /** A changed semester: its dates are worked out again (periods). */
    protected static function booted(): void
    {
        static::saved(fn () => app('semester.periods')->exchangeArray([]));
        static::deleted(fn () => app('semester.periods')->exchangeArray([]));
    }

    /**
     * The dates each semester up to the current one stands for, oldest first: from the day after the one before it (a break
     * belongs to the semester after it, as in current()) to its end. The first has no start and the current one no end:
     * days still to come go by today's enrollment.
     *
     * @return array<int, array{id: int, from: ?string, to: ?string}>
     */
    public static function periods(): array
    {
        $saved = app('semester.periods');
        $today = now()->toDateString();

        if (! isset($saved[$today])) {
            $current = static::current();
            $from = null;
            $periods = [];
            foreach ($current ? static::query()->whereDate('start_date', '<=', $current->start_date)->orderBy('start_date')->get() : [] as $semester) {
                $periods[] = ['id' => $semester->id, 'from' => $from, 'to' => $semester->is($current) ? null : $semester->end_date->toDateString()];
                $from = $semester->end_date->copy()->addDay()->toDateString();
            }
            $saved[$today] = $periods;
        }

        return $saved[$today];
    }

    /** The semester whose enrollments count for this date ('Y-m-d'): see periods. */
    public static function idOn(string $date): ?int
    {
        foreach (static::periods() as $period) {
            if ($period['to'] === null || $date <= $period['to']) {
                return $period['id'];
            }
        }

        return null;
    }

    public function isCurrent(): bool
    {
        return $this->id === static::current()?->id;
    }

    /** "1st Semester" */
    public function termLabel(): string
    {
        return self::TERMS[$this->term] ?? ucfirst($this->term);
    }

    /** "1st Semester, SY 2026-2027" */
    public function label(): string
    {
        return $this->termLabel().', SY '.$this->schoolYear?->name;
    }
}
