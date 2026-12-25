<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\AssignRoleRequest;
use App\Http\Requests\Modules\Admin\CommitUserImportRequest;
use App\Http\Requests\Modules\Admin\ImportUsersRequest;
use App\Http\Requests\Modules\Admin\StoreUserRequest;
use App\Http\Requests\Modules\Admin\UpdateImportRowRequest;
use App\Http\Requests\Modules\Admin\UpdateUserActiveRequest;
use App\Http\Requests\Modules\Admin\UpdateUserRequest;
use App\Http\Requests\Modules\Admin\UserIndexRequest;
use App\Http\Resources\Modules\Admin\EnrollmentResource;
use App\Http\Resources\Modules\Admin\HeadedProgramResource;
use App\Http\Resources\Modules\Admin\SemesterOptionResource;
use App\Http\Resources\Modules\Admin\UserDetailResource;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Http\Resources\Modules\Shared\RoleResource;
use App\Http\Resources\Modules\Shared\UserResource;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\ProgramSection;
use App\Models\Role;
use App\Models\Semester;
use App\Models\User;
use App\Services\EnrollmentService;
use App\Services\UserImportService;
use App\Support\TermFilter;
use App\Support\UserImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class UserController extends Controller
{
    private const IMPORT_CACHE_PREFIX = 'user-import:';

    /** How long a previewed import waits for its commit. */
    private const IMPORT_TTL_MINUTES = 30;

    public function index(UserIndexRequest $request): Response
    {
        // All users (or one role), but not the signed-in administrator: the table searches and pages them in the browser.
        $term = TermFilter::fromRequest($request);
        $users = User::with(['roles', 'program', 'headedPrograms', 'currentEnrollment', 'profile'])
            ->withCount(User::LINKED_RECORDS)
            ->whereKeyNot($request->user()->id)
            ->when($request->validated('role'), fn ($query, $role) => $query->withRole($role))
            ->when($request->validated('status'), fn ($query, $status) => $query->where('activate', $status === 'active'))
            // the School Year / Semester dropdowns: the students enrolled in it (staff are left out then)
            ->tap(fn ($query) => $term->students($query))
            ->get();

        return Inertia::render('Admin/Users/Index', [
            ...$term->props(),
            'users' => UserResource::many($users),
            'filters' => array_filter($request->only('role', 'status')),
            'roles' => $this->roleOptions(),
            'programs' => $this->programOptions(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Users/Form', [
            'user' => null,
            'roles' => $this->roleOptions(),
            'programs' => $this->programOptions(),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $user = DB::transaction(function () use ($validated) {
            $user = User::create([
                'id_number' => $validated['id_number'],
                'email' => $validated['email'],
                // (set below: it needs the last name)
                'password' => Str::random(40),
                'color' => $this->colorFor($validated),
            ]);
            $user->saveName($validated);
            // the starting password "{ID number}-{LAST NAME}", changed at the first sign-in
            $user->update(['password' => $user->resetPassword()]);
            $user->addRole($validated['role']);
            $this->savePrograms($user, $validated);

            return $user;
        });

        return redirect()->route('admin.users.index')->with('success', "{$user->name} was created. Their password is {$user->resetPassword()} until they change it.");
    }

    public function show(User $user): Response|RedirectResponse
    {
        // the administrator and the activity organizer have no page of their own (one of each)
        abort_unless($user->hasAccountPage(), 404);

        // a student's page is their profile (with their enrollments)
        if ($user->hasRole('Student')) {
            return redirect()->route('students.profile', $user);
        }

        $user->load('roles', 'program', 'currentEnrollment', 'enrollments.semester.schoolYear', 'enrollments.program', 'enrollments.section', 'headedPrograms', 'profile');

        return Inertia::render('Admin/Users/Show', [
            'user' => UserDetailResource::one($user),
            // enrollment history: program and year level per semester, newest first
            'enrollments' => EnrollmentResource::many($user->enrollments),
            'semesters' => SemesterOptionResource::many(Semester::query()->with('schoolYear')->get()->sortByDesc(fn (Semester $semester) => $semester->start_date)),
            'yearLevels' => collect(Enrollment::YEAR_LEVELS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            // a program head's programs, each linking to its page
            'headedPrograms' => HeadedProgramResource::many($user->headedPrograms),
            'roles' => $this->roleOptions(),
            'programs' => $this->programOptions(),
        ]);
    }

    public function edit(User $user): Response
    {
        $user->load('roles', 'program', 'currentEnrollment', 'profile');

        return Inertia::render('Admin/Users/Form', [
            'user' => UserResource::one($user),
            'roles' => $this->roleOptions(),
            'programs' => $this->programOptions(),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();
        // a student already: their program, year level and section are changed with Add Enrollment (EnrollmentController), not here
        if ($validated['role'] === 'Student' && $user->hasRole('Student')) {
            unset($validated['program_id'], $validated['year_level'], $validated['section_id']);
        }

        DB::transaction(function () use ($user, $validated) {
            // the name and the ID number cannot be edited
            $user->update(['email' => $validated['email'], 'color' => $this->colorFor($validated, $user)]);

            $user->syncRoles([$validated['role']]);
            $this->savePrograms($user, $validated);
        });

        $page = match (true) {
            $user->hasRole('Student') => route('students.profile', $user),
            $user->hasAccountPage() => route('admin.users.show', $user),
            default => route('admin.users.index'),
        };

        return redirect($page)->with('success', 'User updated successfully!');
    }

    /**
     * A Program Head holds several programs (program_ids) and no program of their own; a student has one
     * program (program_id); administrators and activity organizers have none.
     */
    /** The colour to save: the one chosen, else the role's (students have none). */
    private function colorFor(array $validated, ?User $user = null): ?string
    {
        if ($validated['role'] === 'Student') {
            return null;
        }

        return filled($validated['color'] ?? null)
            ? strtolower($validated['color'])
            : User::suggestedColor($validated['role'], $user?->id);
    }

    private function savePrograms(User $user, array $validated): void
    {
        if ($validated['role'] === 'Program Head') {
            $user->headedPrograms()->sync(array_map('intval', $validated['program_ids'] ?? []));
        } else {
            $user->headedPrograms()->detach();
            $programId = $validated['role'] === 'Student' && isset($validated['program_id']) ? (int) $validated['program_id'] : null;

            // a student's program, year level and section are their enrollment in the current semester
            if ($validated['role'] === 'Student' && $programId !== null) {
                app(EnrollmentService::class)->enrollCurrent(
                    $user,
                    $programId,
                    isset($validated['year_level']) ? (int) $validated['year_level'] : null,
                    // (their section: one of the program and year level, or none)
                    isset($validated['section_id']) ? (int) $validated['section_id'] : null,
                );
            }
        }

        $user->unsetRelation('headedPrograms');
    }

    /**
     * Resets another account's password to "{ID number}-{last name}" (User::resetPassword); a student or a program
     * head then has to choose a new one at their next sign-in (the account setup page, the password only).
     */
    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 403, 'Change your own password on Account Settings.');

        $password = $user->resetPassword();
        $user->forceFill(['password' => $password, 'already_updated_password' => false])->save();

        return back()->with('success', "The password of {$user->name} is reset to {$password}.");
    }

    /**
     * API: turns an account on or off (the users list's toggle switch). A deactivated account cannot sign in and is
     * signed out; an administrator cannot turn off their own account.
     */
    public function setActive(UpdateUserActiveRequest $request, User $user): JsonResponse
    {
        abort_if($user->is($request->user()), 422, 'You cannot deactivate your own account.');

        $user->forceFill(['activate' => $request->boolean('active')])->save();

        return response()->json([
            'message' => $user->activate ? "{$user->name}'s account is active." : "{$user->name}'s account is deactivated.",
            'activate' => $user->activate,
        ]);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot delete your own account!');
        }

        // records are linked to it (attendance, activities, enrollments): it stays; deactivate it instead
        if ($user->hasLinkedRecords()) {
            return back()->with('error', "{$user->name}'s account has linked records (attendance, activities or enrollments), so it cannot be deleted. Deactivate it instead.");
        }

        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'User deleted successfully!');
    }

    public function assignRole(AssignRoleRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();

        $user->syncRoles([$validated['role']]);

        return back()->with('success', 'Role assigned successfully!');
    }

    public function downloadImportTemplate(string $format)
    {
        abort_unless(in_array($format, ['csv', 'xlsx'], true), 404);

        $filename = 'saat-users-template.'.$format;
        // each user's own program (abbreviation) and year level (1-4)
        $programs = Program::notArchived()->orderBy('abbreviation')->pluck('abbreviation')->all();
        $program = fn (int $index) => $programs[$index % max(1, count($programs))] ?? 'BSIT';
        // the first row: a program divided into sections and one of its sections, when there is one
        $sectioned = ProgramSection::query()->whereHas('program', fn ($query) => $query->notArchived()->where('has_sections', true))
            ->with('program')->orderBy('year_level')->orderBy('name')->first();
        $rows = [
            [...UserImportService::HEADERS, UserImportService::SECTION_HEADER],
            // middle name, suffix and section (only for a program divided into sections) may be left blank
            ['2026-00101', 'Juan', 'Santos', 'Dela Cruz', 'Jr.', 'juan.delacruz@example.com', ...($sectioned ? [$sectioned->program->abbreviation, $sectioned->year_level, $sectioned->name] : [$program(0), 1, ''])],
            ['2025-00102', 'Maria', 'Lopez', 'Santos', '', 'maria.santos@example.com', $program(1), 2, ''],
            ['2024-00103', 'Pedro', '', 'Reyes', 'III', 'pedro.reyes@example.com', $program(2), 3, ''],
        ];

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($rows): void {
                $output = fopen('php://output', 'w');
                foreach ($rows as $row) {
                    fputcsv($output, $row);
                }
                fclose($output);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows);

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Import step 1: read and check the file, then show every row for review. Nothing is saved yet.
     */
    public function import(ImportUsersRequest $request, UserImportService $userImportService): RedirectResponse
    {
        try {
            $rows = $userImportService->preview($request->file('import_file'));
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['import_file' => $exception->getMessage()]);
        }

        if ($rows === []) {
            return back()->withErrors(['import_file' => 'The file has no user rows under the header.']);
        }

        $token = Str::random(48);
        Cache::put(self::IMPORT_CACHE_PREFIX.$token, [
            'user_id' => $request->user()->id,
            'file_name' => $request->file('import_file')->getClientOriginalName(),
            'rows' => $rows,
        ], now()->addMinutes(self::IMPORT_TTL_MINUTES));

        return redirect()->route('admin.users.import.preview', $token);
    }

    /**
     * Import step 2: one row per user, with its status, for the administrator to verify.
     */
    public function importPreview(Request $request, string $token, UserImportService $userImportService): Response
    {
        $import = $this->pendingImport($request, $token);
        $rows = collect($import['rows']);

        return Inertia::render('Admin/Users/ImportPreview', [
            'token' => $token,
            'fileName' => $import['file_name'],
            // for fixing a row's program and year level
            'programs' => ProgramResource::many(Program::notArchived()->orderBy('abbreviation')->get()),
            'yearLevels' => collect(Enrollment::YEAR_LEVELS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'rows' => $rows->values(),
            'counts' => [
                'total' => $rows->count(),
                'ready' => $rows->where('status', 'ready')->count(),
                'duplicate' => $rows->where('status', 'duplicate')->count(),
                'invalid' => $rows->where('status', 'invalid')->count(),
            ],
            'defaultPassword' => $userImportService->defaultPassword(),
            'expiresInMinutes' => self::IMPORT_TTL_MINUTES,
        ]);
    }

    /**
     * Fix one user during the review (name or email); every row is checked again.
     */
    public function updateImportRow(UpdateImportRowRequest $request, string $token, int $row, UserImportService $userImportService): RedirectResponse
    {
        $import = $this->pendingImport($request, $token);

        abort_unless(collect($import['rows'])->contains(fn (array $item) => (int) $item['row'] === $row), 404);

        $import['rows'] = $userImportService->updateRow($import['rows'], $row, $request->validated());
        Cache::put(self::IMPORT_CACHE_PREFIX.$token, $import, now()->addMinutes(self::IMPORT_TTL_MINUTES));

        return redirect()->route('admin.users.import.preview', $token)->with('success', "Row {$row} updated.");
    }

    /**
     * Create the accounts the administrator kept. Each account is one queued UserAccountGenerationJob in a job batch;
     * the administrator watches its progress (0-100 %) on the progress page.
     */
    public function commitImport(CommitUserImportRequest $request, string $token, UserImportService $userImportService): RedirectResponse
    {
        $import = $this->pendingImport($request, $token);

        $studentRole = Role::where('name', 'Student')->first();
        if (! $studentRole) {
            return back()->with('error', 'The Student role is not configured. Contact your system administrator.');
        }

        // Pull first so a double click cannot import the same file twice.
        Cache::forget(self::IMPORT_CACHE_PREFIX.$token);

        $plan = $userImportService->plan($import['rows'], $request->validated('rows'));

        if ($plan['create'] === []) {
            return $this->importResult($userImportService->summary($plan, count($import['rows']), []));
        }

        $batch = UserImportBatch::start($request->user(), $plan, count($import['rows']), $studentRole);

        return redirect()->route('admin.users.import.progress', $batch->id);
    }

    /**
     * Progress of a queued import (the page reloads this every second while the batch runs).
     */
    public function importProgress(Request $request, string $batch): Response
    {
        $found = UserImportBatch::find($batch, $request->user());
        abort_unless($found, 404, 'This import has finished or does not exist.');

        return Inertia::render('Admin/Users/ImportProgress', [
            'batch' => UserImportBatch::status($found),
        ]);
    }

    /**
     * Stop a queued import: accounts already created stay, the rest are not created.
     */
    public function cancelImportBatch(Request $request, string $batch): RedirectResponse
    {
        $found = UserImportBatch::find($batch, $request->user());
        abort_unless($found, 404);

        if (! $found->finished()) {
            $found->cancel();
        }

        return back()->with('info', 'Import stopped. Accounts already created were kept.');
    }

    /**
     * When the batch is done (or stopped): the import summary on the users page.
     */
    public function finishImport(Request $request, string $batch, UserImportService $userImportService): RedirectResponse
    {
        $found = UserImportBatch::find($batch, $request->user());
        abort_unless($found, 404, 'This import has finished or does not exist.');

        if (! $found->finished() && ! $found->cancelled()) {
            return redirect()->route('admin.users.import.progress', $found->id);
        }

        return $this->importResult(UserImportBatch::result($found, $userImportService));
    }

    /** The users page with the import summary (and a downloadable error report when rows failed). */
    private function importResult(array $result): RedirectResponse
    {
        $message = "Imported {$result['imported']} users.";
        if ($result['skipped'] > 0) {
            $message .= " {$result['skipped']} unselected rows were skipped.";
        }
        if ($result['failed'] > 0) {
            $message .= " {$result['failed']} rows could not be imported.";
        }

        $redirect = redirect()->route('admin.users.index')->with([
            'import_summary' => [
                'processed' => $result['processed'],
                'imported' => $result['imported'],
                'failed' => $result['failed'],
                'duplicates' => $result['duplicates'],
            ],
            'import_errors' => $result['errors'],
            'import_message' => $message,
        ]);

        if ($result['errors'] !== []) {
            $errorToken = Str::random(48);
            Cache::put('user-import-errors:'.$errorToken, $result['errors'], now()->addMinutes(30));
            $redirect->with('import_error_report_url', route('admin.users.import-errors', $errorToken));
        }

        return $redirect;
    }

    /**
     * Throw away a previewed import.
     */
    public function cancelImport(Request $request, string $token): RedirectResponse
    {
        $this->pendingImport($request, $token);
        Cache::forget(self::IMPORT_CACHE_PREFIX.$token);

        return redirect()->route('admin.users.index')->with('info', 'Import cancelled. No users were created.');
    }

    /** A previewed import belongs to the administrator who uploaded it, and expires. */
    private function pendingImport(Request $request, string $token): array
    {
        $import = Cache::get(self::IMPORT_CACHE_PREFIX.$token);

        abort_unless(is_array($import) && (int) $import['user_id'] === (int) $request->user()->id, 404, 'This import has expired or was already committed. Upload the file again.');

        return $import;
    }

    public function downloadImportErrors(string $token)
    {
        $errors = Cache::pull('user-import-errors:'.$token);
        abort_unless(is_array($errors), 404);

        return response()->streamDownload(function () use ($errors): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Row', 'Email', 'Error']);

            foreach ($errors as $error) {
                fputcsv($output, [
                    $this->safeCsvValue((string) $error['row']),
                    $this->safeCsvValue($error['email']),
                    $this->safeCsvValue($error['reason']),
                ]);
            }

            fclose($output);
        }, 'saat-user-import-errors.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function safeCsvValue(string $value): string
    {
        return preg_match('/^[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }

    private function roleOptions(): array
    {
        return RoleResource::many(Role::all());
    }

    private function programOptions(): array
    {
        // (a student of a program divided into sections is put in one)
        return ProgramResource::many(Program::notArchived()->with(['sections' => fn ($sections) => $sections->whereHas('program', fn ($program) => $program->where('has_sections', true))])->orderBy('abbreviation')->get());
    }
}
