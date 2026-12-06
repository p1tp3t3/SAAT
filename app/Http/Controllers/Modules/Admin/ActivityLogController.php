<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\ActivityLogIndexRequest;
use App\Http\Resources\Modules\Admin\ActivityLogResource;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Models\ActivityLog;
use App\Models\Program;
use App\Models\ReportFilter;
use App\Services\SystemReportService;
use App\Support\ActivityLog as Log;
use App\Support\TermFilter;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The users' activity log (administrators): every change people made, and every sign-in, newest first.
 */
class ActivityLogController extends Controller
{
    /** Shown at most (the filters narrow it down). */
    public const LIMIT = 500;

    public function index(ActivityLogIndexRequest $request): Response
    {
        $filters = $request->filters();
        // the period of the report filter: a school year / semester, or a date range
        $term = TermFilter::fromRequest($request);
        // whose: a role and, for program heads and students, a program (students: and a year level)
        [$role, $programId, $yearLevel] = SystemReportService::roleFilter($request);

        $query = ActivityLog::query()
            ->with('user.roles')
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('category', $category))
            ->when($role, fn (Builder $query) => $query->whereHas('user', fn (Builder $users) => SystemReportService::accounts($users, $role, $programId, $yearLevel)))
            ->when($term->from(), fn (Builder $query, $from) => $query->where('created_at', '>=', $from))
            ->when($term->to(), fn (Builder $query, $to) => $query->where('created_at', '<=', $to))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(fn (Builder $match) => $match
                ->where('description', 'like', "%{$search}%")
                ->orWhere('ip_address', 'like', "%{$search}%")
                ->orWhereHas('user', fn (Builder $user) => $user->whereNameOrEmailLike($search))));

        return Inertia::render('Admin/ActivityLogs/Index', [
            'entries' => ActivityLogResource::many((clone $query)->latest('created_at')->latest('id')->limit(self::LIMIT)->get()),
            'total' => $query->count(),
            'limit' => self::LIMIT,
            'filters' => array_filter([...$filters, 'role' => $role, 'program_id' => $programId, 'year_level' => $yearLevel]),
            'roles' => SystemReportService::roleOptions(),
            'programRoles' => ReportFilter::PROGRAM_ROLES,
            'yearLevelRole' => ReportFilter::YEAR_LEVEL_ROLE,
            'yearLevels' => SystemReportService::yearLevelOptions(),
            'programs' => ProgramResource::many(Program::orderBy('abbreviation')->get()),
            'categories' => collect(Log::CATEGORIES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
            // overall: every entry in the log
            'totals' => [
                'changes' => ActivityLog::where('category', '!=', 'auth')->count(),
                'sign_ins' => ActivityLog::where('action', 'login')->count(),
                'failed_sign_ins' => ActivityLog::whereIn('action', ['login.failed', 'login.refused'])->count(),
            ],
            ...$term->props(),
        ]);
    }
}
