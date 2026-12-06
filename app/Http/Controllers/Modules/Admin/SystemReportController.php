<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Admin\ActivityLogResource;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Http\Resources\Modules\Shared\UserResource;
use App\Models\Program;
use App\Models\ReportFilter;
use App\Services\SystemReportService;
use App\Support\TermFilter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The administrators' Reports (they run the system: accounts, security and the logs; attendance and activities are the
 * activity organizers'). Both pages take the report filter (App\Support\TermFilter: a school year / semester, or a date
 * range) and show what happened in that period (App\Services\SystemReportService); Generate Report makes their PDFs.
 * - Users: the accounts (by role, active or not, students by program) and those created in the period
 * - Security & Logs: sign-ins, failed and refused sign-ins, lockouts, the log entries by category, and the security
 *   events
 */
class SystemReportController extends Controller
{
    public function __construct(private SystemReportService $reports) {}

    public function users(Request $request): Response
    {
        $term = TermFilter::fromRequest($request);
        [$role, $programId, $yearLevel] = SystemReportService::roleFilter($request);
        $report = $this->reports->users($term->from(), $term->to(), $role, $programId, $yearLevel);

        return Inertia::render('Admin/Reports/Users', [
            ...$report,
            'newAccounts' => UserResource::many($report['newAccounts']),
            'periodLabel' => $term->label(),
            ...$this->filterProps($role, $programId, $yearLevel),
            ...$term->props(),
        ]);
    }

    public function security(Request $request): Response
    {
        $term = TermFilter::fromRequest($request);
        [$role, $programId, $yearLevel] = SystemReportService::roleFilter($request);
        $report = $this->reports->security($term->from(), $term->to(), $role, $programId, $yearLevel);

        return Inertia::render('Admin/Reports/Security', [
            ...$report,
            'events' => ActivityLogResource::many($report['events']),
            'periodLabel' => $term->label(),
            ...$this->filterProps($role, $programId, $yearLevel),
            ...$term->props(),
        ]);
    }

    /** The filter bar's role (and, for program heads and students, program): the choices and what is picked. */
    private function filterProps(?string $role, ?int $programId, ?int $yearLevel): array
    {
        return [
            'roles' => SystemReportService::roleOptions(),
            'programRoles' => ReportFilter::PROGRAM_ROLES,
            'yearLevelRole' => ReportFilter::YEAR_LEVEL_ROLE,
            'yearLevels' => SystemReportService::yearLevelOptions(),
            'programs' => ProgramResource::many(Program::orderBy('abbreviation')->get()),
            'filters' => array_filter(['role' => $role, 'program_id' => $programId, 'year_level' => $yearLevel]),
        ];
    }
}
