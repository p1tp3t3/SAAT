<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\ProgramRequest;
use App\Http\Resources\Modules\Admin\ProgramListResource;
use App\Http\Resources\Modules\Admin\ProgramStudentResource;
use App\Http\Resources\Modules\Shared\ActivitySeriesResource;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\User;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Programs: administrators add, edit, delete / archive and restore them; activity organizers only see the list and
 * each program's view (index and show are open to both: the viewPrograms gate).
 */
class ProgramController extends Controller
{
    /** ?view=archived: the archived programs (they can be restored). */
    public function index(Request $request): Response
    {
        // the archived ones: administrators only (activity organizers see the programs in use)
        $view = $request->query('view') === 'archived' && Gate::allows('viewAdmin') ? 'archived' : 'active';

        $programs = Program::withCount('users')
            ->when($view === 'archived', fn ($query) => $query->archived(), fn ($query) => $query->notArchived())
            ->orderBy('abbreviation')
            ->get();

        return Inertia::render('Admin/Programs/Index', [
            'programs' => ProgramListResource::many($programs),
            'view' => $view,
            'archivedCount' => Program::archived()->count(),
            'canManage' => Gate::allows('viewAdmin'),
        ]);
    }

    /** A program: its details, program head, students (by year level in the current semester) and activities. */
    public function show(Program $program): Response
    {
        $students = User::query()->withRole('Participant')->inProgram($program->id)->with('currentEnrollment')->orderByName()->get();
        // its program head (one per program; a program head can handle several programs)
        $head = User::query()->whereHas('headedPrograms', fn ($programs) => $programs->whereKey($program->id))->with('headedPrograms')->first();
        $activities = ActivitySchedule::query()->notArchived()->forPrograms([$program->id])->orderByStart('desc')->get();
        // each activity once, with only its schedules open to this program (its page lists them all)
        $series = Activity::query()->whereKey($activities->pluck('activity_id')->unique())->with('organizer')->get()
            ->each(fn (Activity $item) => $item->setRelation('schedules', $activities->where('activity_id', $item->id)->values()))
            ->sortByDesc(fn (Activity $item) => $item->schedules->max('start_date'))
            ->values();
        $byYear = $students->countBy(fn (User $student) => $student->currentEnrollment?->year_level ?? 0);

        return Inertia::render('Admin/Programs/Show', [
            'program' => [
                ...ProgramResource::one($program),
                'archived' => $program->isArchived(),
                'archived_on' => Present::date($program->archived_at),
                'created_on' => Present::date($program->created_at),
                'updated_on' => Present::date($program->updated_at),
                'deletable' => $program->linkedRecordsCount() === 0,
            ],
            'stats' => [
                'students' => $students->count(),
                'activities' => ActivitySchedule::countActivities($activities),
                'schedules' => $activities->count(),
            ],
            'yearLevels' => [
                ...collect(Enrollment::YEAR_LEVELS)->map(fn (string $label, int $level) => ['level' => $level, 'label' => $label, 'count' => $byYear->get($level, 0)])->values(),
                ['level' => null, 'label' => 'Not enrolled this semester', 'count' => $byYear->get(0, 0)],
            ],
            'students' => ProgramStudentResource::many($students),
            'activities' => ActivitySeriesResource::many($series),
            'programHead' => $head ? [
                'id' => $head->id,
                'name' => $head->name,
                'email' => $head->email,
                // their profile, for administrators (the only ones who can open it)
                'profile_url' => Gate::allows('viewAdmin') ? route('admin.users.show', $head) : null,
                'programs' => $head->headedPrograms->map(fn (Program $headed) => ['id' => $headed->id, 'abbreviation' => $headed->abbreviation, 'program_name' => $headed->program_name])->values(),
            ] : null,
            'canManage' => Gate::allows('viewAdmin'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Programs/Form', ['program' => null]);
    }

    public function store(ProgramRequest $request): RedirectResponse|JsonResponse
    {
        $program = Program::create($request->validated());

        return $this->done(redirect()->route('admin.programs.index'), 'Program created successfully.', ['program' => ProgramResource::one($program)], 201);
    }

    public function edit(Program $program): Response
    {
        return Inertia::render('Admin/Programs/Form', ['program' => ProgramResource::one($program)]);
    }

    public function update(ProgramRequest $request, Program $program): RedirectResponse|JsonResponse
    {
        $program->update($request->validated());

        return $this->done(redirect()->route('admin.programs.index'), 'Program updated successfully.', ['program' => ProgramResource::one($program->fresh())]);
    }

    /** Deleted when nothing uses it; otherwise archived, so the users, enrollments and activities keep it. */
    public function destroy(Program $program): RedirectResponse|JsonResponse
    {
        $records = $program->linkedRecordsCount();
        if ($records > 0) {
            $program->update(['archived_at' => $program->archived_at ?? now()]);

            return $this->done(
                redirect()->route('admin.programs.index'),
                "Program archived: {$records} linked ".($records === 1 ? 'record uses' : 'records use').' it, so it is kept for them and no longer offered for new accounts or activities.',
                ['archived' => true],
            );
        }

        $program->delete();

        return $this->done(redirect()->route('admin.programs.index'), 'Program deleted successfully.', ['archived' => false]);
    }

    /** Offers an archived program again for new accounts and activities. */
    public function restore(Program $program): RedirectResponse|JsonResponse
    {
        $program->update(['archived_at' => null]);

        return $this->done(back(), 'Program restored.');
    }
}
