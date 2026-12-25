<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Program extends Model
{
    protected $table = 'program';

    protected $fillable = [
        'program_name',
        'abbreviation',
        'has_sections',
        'archived_at',
    ];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'has_sections' => 'boolean'];
    }

    /** Programs that can be chosen for new accounts and activities. */
    public function scopeNotArchived(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function scopeArchived(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * How many records use the program (users, enrollment history, activities or days of activities limited to it).
     * A program in use is archived instead of deleted.
     */
    public function linkedRecordsCount(): int
    {
        return Enrollment::where('program_id', $this->id)->count()
            + $this->activities()->count()
            + $this->activitySchedules()->count();
    }

    /**
     * Its sections, by year level then name (used when has_sections is on; turned off, they are kept but no longer
     * offered: the students and activities that have them keep them).
     */
    public function sections(): HasMany
    {
        return $this->hasMany(ProgramSection::class)->orderBy('year_level')->orderBy('name');
    }

    /** The students in it now: those whose newest enrollment is in it. */
    public function users(): HasManyThrough
    {
        return $this->hasManyThrough(User::class, Enrollment::class, 'program_id', 'id', 'id', 'user_id')->where('enrollments.id', Enrollment::newestId());
    }

    /**
     * Activities limited to this program (program_scope = specific; activity_schedule_program).
     */
    public function activities(): BelongsToMany
    {
        return $this->belongsToMany(ActivitySchedule::class, 'activity_schedule_program')->withTimestamps();
    }

    /**
     * Days of activities limited to this program, when the days have their own students (activity_day_program).
     */
    public function activitySchedules(): BelongsToMany
    {
        return $this->belongsToMany(ActivityDay::class, 'activity_day_program');
    }
}
