<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;

/**
 * A student's enrollment in one semester: the program and year level they had then, and their section in it when the
 * program is divided into sections (program_section_id).
 * Together they are the student's history (previous programs and year levels).
 */
class Enrollment extends Model
{
    public const YEAR_LEVELS = [
        1 => '1st Year',
        2 => '2nd Year',
        3 => '3rd Year',
        4 => '4th Year',
    ];

    public const STATUSES = ['enrolled', 'dropped', 'graduated'];

    protected $fillable = ['user_id', 'semester_id', 'program_id', 'year_level', 'program_section_id', 'status'];

    protected $casts = [
        'year_level' => 'integer',
        'program_section_id' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /** Their section in this semester (none when the program has no sections or they are not put in one). */
    public function section(): BelongsTo
    {
        return $this->belongsTo(ProgramSection::class, 'program_section_id');
    }

    /** The id of their section in this semester, or null. */
    public function sectionId(): ?int
    {
        return $this->program_section_id;
    }

    /**
     * For where('enrollments.id', ...): the id of the student's newest enrollment (of the latest semester they were enrolled in),
     * which is their program now.
     */
    public static function newestId(): \Closure
    {
        return fn (Builder $newest) => $newest->select('newest.id')->from('enrollments as newest')
            ->join('semesters', 'semesters.id', '=', 'newest.semester_id')
            ->whereColumn('newest.user_id', 'enrollments.user_id')
            ->orderByDesc('semesters.start_date')->orderByDesc('newest.id')
            ->limit(1);
    }

    public static function yearLevelLabel(?int $yearLevel): ?string
    {
        return $yearLevel === null ? null : (self::YEAR_LEVELS[$yearLevel] ?? $yearLevel.'th Year');
    }

    /** "1st Year · Section A" (a program divided into sections), else the year level only. */
    public static function levelLabel(?self $enrollment): ?string
    {
        $level = self::yearLevelLabel($enrollment?->year_level);

        return $enrollment?->section ? $level.' · Section '.$enrollment->section->name : $level;
    }

    /** "BSN 1-A": a section with its program, for analytics groups (null: not in a section). */
    public static function sectionGroup(?self $enrollment, ?string $program): ?string
    {
        return $enrollment?->section ? trim(($program ?? '').' '.$enrollment->section->code()) : null;
    }
}
