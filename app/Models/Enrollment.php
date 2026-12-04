<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's enrollment in one semester: the program and year level they had then.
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

    protected $fillable = ['user_id', 'semester_id', 'program_id', 'year_level', 'status'];

    protected $casts = [
        'year_level' => 'integer',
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

    public static function yearLevelLabel(?int $yearLevel): ?string
    {
        return $yearLevel === null ? null : (self::YEAR_LEVELS[$yearLevel] ?? $yearLevel.'th Year');
    }
}
