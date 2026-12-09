<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Http\Resources\Modules\Shared\UserResource;
use App\Models\Program;
use App\Models\ReportFilter;
use App\Models\User;
use App\Services\SystemReportService;
use App\Support\TermFilter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The administrators' Users report: the accounts (by role, active or not, students by program) and those created in the
 * period of the report filter (App\Support\TermFilter: a school year / semester, or a date range). Their other report is
 * the activity log (ActivityLogController); Generate Report makes the PDFs of both (App\Services\SystemReportService).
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
            // the list of the Accounts, Active and Inactive cards: sent when one is clicked
            'accounts' => Inertia::optional(fn () => UserResource::many(
                SystemReportService::accounts(User::query(), $role, $programId, $yearLevel)->with(['roles', 'program', 'headedPrograms', 'profile'])->latest('created_at')->latest('id')->get()
            )),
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
