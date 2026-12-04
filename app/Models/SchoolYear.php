<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A school year (e.g. 2026-2027) with its two semesters.
 * The current school year is the one holding the current semester (by date).
 */
class SchoolYear extends Model
{
    protected $fillable = ['name', 'start_date', 'end_date'];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    /** The school year holding the current semester. */
    public static function current(): ?self
    {
        return Semester::current()?->schoolYear;
    }

    public function isCurrent(): bool
    {
        return Semester::current()?->school_year_id === $this->id;
    }

    public function semesters(): HasMany
    {
        return $this->hasMany(Semester::class)->orderBy('start_date');
    }
}
