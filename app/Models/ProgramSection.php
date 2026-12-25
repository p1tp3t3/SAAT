<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A section of a program's year level (e.g. BSIT 1st Year, section A), for a program divided into sections
 * (Program::has_sections). Students are put in one each semester (Enrollment::section); an activity can be limited
 * to some (activity_schedule_section, activity_day_section).
 */
class ProgramSection extends Model
{
    protected $fillable = ['program_id', 'year_level', 'name', 'archived_at'];

    protected $casts = [
        'program_id' => 'integer',
        'year_level' => 'integer',
        'archived_at' => 'datetime',
    ];

    /** Not archived: the ones that can be given to students and activities. */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * Of these sections, the ids of those that students or activities use (they are archived, not removed): three queries.
     *
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    public static function usedIds(array $ids): array
    {
        return collect(['enrollments', 'activity_schedule_section', 'activity_day_section'])
            ->flatMap(fn (string $table) => DB::table($table)->whereIn('program_section_id', $ids)->distinct()->pluck('program_section_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** Marks each of these sections with in_use (the program form: a section in use is archived, not removed). */
    public static function markUse(Collection $sections): void
    {
        $used = self::usedIds($sections->pluck('id')->all());
        $sections->each(fn (self $section) => $section->setAttribute('in_use', in_array($section->id, $used, true)));
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /** The enrollments put in it (a student in one semester each). */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** "1-A": its year level and name. */
    public function code(): string
    {
        return $this->year_level.'-'.$this->name;
    }

    /** Whether students or activities use it (it is then kept). */
    public function inUse(): bool
    {
        return $this->enrollments()->exists()
            || DB::table('activity_schedule_section')->where('program_section_id', $this->id)->exists()
            || DB::table('activity_day_section')->where('program_section_id', $this->id)->exists();
    }

    /** [id, program_id, year_level, name]: what an activity's audience keeps of it (see App\Support\Sections). */
    public function row(): array
    {
        return ['id' => (int) $this->id, 'program_id' => (int) $this->program_id, 'year_level' => (int) $this->year_level, 'name' => $this->name];
    }
}
