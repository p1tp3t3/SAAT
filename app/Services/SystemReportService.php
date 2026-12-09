<?php

namespace App\Services;

use App\Models\ActivityLog as LogEntry;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\ReportFilter;
use App\Models\Role;
use App\Models\User;
use App\Support\ActivityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The administrators' reports (the Users and Activity Logs pages, and their PDFs from Generate Report), over a
 * period (either end may be open: everything) and for a role (the accounts of that role, and what they did), and for
 * program heads and students a program (the program heads heading it, its students).
 */
class SystemReportService
{
    /** The most rows a list holds. */
    public const LIMIT = 500;

    /** What the totals of the log count (logsOf). */
    public const LOG_KINDS = ['changes', 'sign_ins', 'failed_sign_ins'];

    /** The most log entries a report lists (a PDF of more takes over a minute to make). */
    public const LOG_LIMIT = 1000;

    /**
     * The accounts (of a role): totals, by role, students by program, and the accounts created in the period (models,
     * with roles, program and headedPrograms).
     */
    public function users(?Carbon $from, ?Carbon $to, ?string $role = null, ?int $programId = null, ?int $yearLevel = null): array
    {
        $accounts = self::accounts(User::query(), $role, $programId, $yearLevel);
        // the students counted by program (of the year level picked)
        $students = fn () => self::accounts(User::query(), 'Participant', null, $role === 'Participant' ? $yearLevel : null);
        $created = fn (Builder $query) => $query
            ->when($from, fn ($query, $from) => $query->where('users.created_at', '>=', $from))
            ->when($to, fn ($query, $to) => $query->where('users.created_at', '<=', $to));

        return [
            'totals' => [
                'accounts' => (clone $accounts)->count(),
                'active' => (clone $accounts)->where('activate', true)->count(),
                'inactive' => (clone $accounts)->where('activate', false)->count(),
                'new' => $created(clone $accounts)->count(),
            ],
            'byRole' => Role::query()->when($role, fn ($query, $name) => $query->where('name', $name))->orderBy('id')->get()->map(fn (Role $role) => [
                'key' => $role->name,
                'label' => $role->display_name ?? $role->name,
                'total' => (clone $accounts)->withRole($role->name)->count(),
                'active' => (clone $accounts)->withRole($role->name)->where('activate', true)->count(),
                'new' => $created((clone $accounts)->withRole($role->name))->count(),
            ])->values()->all(),
            // the students' programs (none when another role is picked)
            'byProgram' => Program::query()
                ->when($role && $role !== 'Participant', fn ($query) => $query->whereRaw('1 = 0'))
                ->when($role === 'Participant' && $programId, fn ($query) => $query->whereKey($programId))
                ->orderBy('abbreviation')
                ->get()
                ->map(fn (Program $program) => [
                    'key' => $program->id,
                    'label' => $program->abbreviation,
                    'students' => $students()->inProgram($program->id)->count(),
                    'new' => $created($students()->inProgram($program->id))->count(),
                ])
                ->values()
                ->all(),
            'newAccounts' => $created(clone $accounts)->with(['roles', 'program', 'headedPrograms'])->latest('created_at')->limit(self::LIMIT)->get(),
        ];
    }

    /**
     * The activity log in the period: totals, by category, and the entries, newest first (models, with user.roles; the latest
     * LOG_LIMIT).
     */
    public function logs(?Carbon $from, ?Carbon $to, ?string $role = null, ?int $programId = null, ?int $yearLevel = null): array
    {
        $logs = fn () => self::logEntries($from, $to, $role, $programId, $yearLevel);
        $byCategory = $logs()->selectRaw('category, count(*) as total')->groupBy('category')->pluck('total', 'category');

        return [
            'totals' => ['entries' => (int) $byCategory->sum(), ...self::logTotals($logs())],
            'byCategory' => $byCategory
                ->map(fn ($total, string $category) => ['label' => ActivityLog::CATEGORIES[$category] ?? ucfirst($category), 'total' => (int) $total])
                ->sortByDesc('total')
                ->values()
                ->all(),
            'entries' => $logs()->with('user.roles')->latest('created_at')->latest('id')->limit(self::LOG_LIMIT)->get(),
        ];
    }

    /** The log entries of a period, and of what the accounts of a role (and program, year level) did. */
    public static function logEntries(?Carbon $from, ?Carbon $to, ?string $role = null, ?int $programId = null, ?int $yearLevel = null): Builder
    {
        return LogEntry::query()
            ->when($role, fn (Builder $query) => $query->whereHas('user', fn (Builder $users) => self::accounts($users, $role, $programId, $yearLevel)))
            ->when($from, fn (Builder $query) => $query->where('created_at', '>=', $from))
            ->when($to, fn (Builder $query) => $query->where('created_at', '<=', $to));
    }

    /** How many of these log entries are changes, sign-ins and failed sign-ins (a wrong password, a deactivated account). */
    public static function logTotals(Builder $logs): array
    {
        return collect(self::LOG_KINDS)->mapWithKeys(fn (string $kind) => [$kind => self::logsOf(clone $logs, $kind)->count()])->all();
    }

    /** The log entries of a kind (LOG_KINDS). */
    public static function logsOf(Builder $logs, string $kind): Builder
    {
        return match ($kind) {
            'changes' => $logs->where('category', '!=', 'auth'),
            'sign_ins' => $logs->where('action', 'login'),
            'failed_sign_ins' => $logs->whereIn('action', ['login.failed', 'login.refused']),
        };
    }

    /**
     * The accounts of a role (none: every account) and, for program heads and students, of a program: the program heads
     * heading it, or its students; for students, of a year level (this semester's enrollment).
     */
    public static function accounts(Builder $users, ?string $role, ?int $programId = null, ?int $yearLevel = null): Builder
    {
        return $users
            ->when($role, fn (Builder $query, string $role) => $query->withRole($role))
            ->when($programId && in_array($role, ReportFilter::PROGRAM_ROLES, true), fn (Builder $query) => $role === 'Participant'
                ? $query->inProgram($programId)
                : $query->whereHas('headedPrograms', fn (Builder $programs) => $programs->whereKey($programId)))
            ->when($yearLevel && $role === ReportFilter::YEAR_LEVEL_ROLE, fn (Builder $query) => $query
                ->whereHas('currentEnrollment', fn (Builder $enrollment) => $enrollment->where('year_level', $yearLevel)));
    }

    /**
     * The role, program and year level picked on a page (?role, ?program_id, ?year_level): the program only with a role
     * that has one (program heads, students), the year level only for students.
     *
     * @return array{0: ?string, 1: ?int, 2: ?int}
     */
    public static function roleFilter(Request $request): array
    {
        $role = (string) $request->input('role', '');
        $role = in_array($role, ReportFilter::ROLES, true) ? $role : null;
        $programId = in_array($role, ReportFilter::PROGRAM_ROLES, true) ? ($request->integer('program_id') ?: null) : null;

        $yearLevel = $role === ReportFilter::YEAR_LEVEL_ROLE ? $request->integer('year_level') : 0;

        return [
            $role,
            $programId && Program::whereKey($programId)->exists() ? $programId : null,
            array_key_exists($yearLevel, Enrollment::YEAR_LEVELS) ? $yearLevel : null,
        ];
    }

    /** The roles to pick from: [{ value, label }]. */
    public static function roleOptions(): array
    {
        return Role::query()->whereIn('name', ReportFilter::ROLES)->orderBy('id')->get()
            ->map(fn (Role $role) => ['value' => $role->name, 'label' => $role->display_name ?: $role->name])
            ->values()
            ->all();
    }

    /** The year levels to pick from: [{ value, label }]. */
    public static function yearLevelOptions(): array
    {
        return collect(Enrollment::YEAR_LEVELS)->map(fn (string $label, int $level) => ['value' => $level, 'label' => $label])->values()->all();
    }
}
