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
