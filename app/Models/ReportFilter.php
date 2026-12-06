<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A saved report filter (Generate Report): the type of report, its period (a date range, or a school year and
 * optionally one of its semesters) and optionally a program. Each one generates its report as a PDF
 * (App\Http\Controllers\Modules\Shared\Report\ReportGeneratorController).
 */
class ReportFilter extends Model
{
    /** The activity organizers' and program heads' reports (attendance). */
    public const TYPES = [
        'attendance' => 'Attendance Records',
        'activities' => 'Activity Summary',
        'students' => 'Student Attendance Summary',
        'analytics' => 'Attendance Analytics',
    ];

    /** The administrators' reports (the system: accounts, security and the logs). */
    public const ADMIN_TYPES = [
        'users' => 'User Accounts',
        'security' => 'Security & Logs',
    ];

    /** An administrator's report (users, security): by role, not by program. */
    public function isAdminType(): bool
    {
        return array_key_exists($this->type, self::ADMIN_TYPES);
    }

    /** The role's name as shown ("Participant" is a student). */
    public static function roleLabel(?string $role): ?string
    {
        return $role === null ? null : (Role::where('name', $role)->value('display_name') ?: $role);
    }

    /** The types of report a user can make: [value => label]. */
    public static function typesFor(User $user): array
    {
        return [
            ...($user->hasRole(['Activity Organizer', 'Program Head']) ? self::TYPES : []),
            ...($user->hasRole('Administrator') ? self::ADMIN_TYPES : []),
        ];
    }

    protected $fillable = ['user_id', 'name', 'type', 'period', 'date_from', 'date_to', 'school_year_id', 'semester_id', 'program_id', 'role', 'year_level'];

    /** The roles an administrator's report can be narrowed to. */
    public const ROLES = ['Administrator', 'Activity Organizer', 'Program Head', 'Participant'];

    /** The roles that belong to a program (a student's program, the programs a program head heads): only they take one. */
    public const PROGRAM_ROLES = ['Program Head', 'Participant'];

    /** The role that has a year level (students). */
    public const YEAR_LEVEL_ROLE = 'Participant';

    protected $casts = [
        'date_from' => 'date',
        'date_to' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? self::ADMIN_TYPES[$this->type] ?? ucfirst($this->type);
    }

    /** The period's first and last day, and how to name it: [from, to, label]. */
    public function period(): array
    {
        if ($this->period === 'term') {
            $semester = $this->semester;
            $year = $semester?->schoolYear ?? $this->schoolYear;
            $range = $semester ?? $year;

            return [
                $range->start_date->copy()->startOfDay(),
                $range->end_date->copy()->endOfDay(),
                $semester ? $semester->label() : 'SY '.$year->name,
            ];
        }

        $from = Carbon::parse($this->date_from)->startOfDay();
        $to = Carbon::parse($this->date_to)->endOfDay();

        return [$from, $to, $from->format('M d, Y').' - '.$to->format('M d, Y')];
    }
}
