<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\ProgramRequest;
use App\Http\Resources\Modules\Admin\ProgramDetailResource;
use App\Http\Resources\Modules\Admin\ProgramHeadResource;
use App\Http\Resources\Modules\Admin\ProgramListResource;
use App\Http\Resources\Modules\Admin\ProgramStudentResource;
use App\Http\Resources\Modules\Shared\ActivitySeriesResource;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Http\Resources\Modules\Shared\RollingAverageResource;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\ProgramSection;
use App\Models\User;
use App\Services\ProgramAttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        // (with its sections: the edit form shows them)
        $programs = Program::withCount('users')->with('sections')
            ->when($view === 'archived', fn ($query) => $query->archived(), fn ($query) => $query->notArchived())
            ->orderBy('abbreviation')
            ->get();
        ProgramSection::markUse($programs->flatMap->sections);

        return Inertia::render('Admin/Programs/Index', [
            'programs' => ProgramListResource::many($programs),
            'view' => $view,
            'canManage' => Gate::allows('viewAdmin'),
        ]);
    }

    /** A program: its details, program head, students (by year level and section in the current semester) and activities. */
    public function show(Program $program, ProgramAttendanceService $attendance): Response
    {
        $students = User::query()->withRole('Student')->inProgram($program->id)->with('currentEnrollment.section')->orderByName()->get();
        // its program head (one per program; a program head can handle several programs)
        $head = User::query()->whereHas('headedPrograms', fn ($programs) => $programs->whereKey($program->id))->first();
        $activities = ActivitySchedule::query()->notArchived()->forPrograms([$program->id])->orderByStart('desc')->get();
        // each activity once, with only its schedules open to this program (its page lists them all)
        $series = Activity::query()->whereKey($activities->pluck('activity_id')->unique())->with('organizer')->get()
            ->each(fn (Activity $item) => $item->setRelation('schedules', $activities->where('activity_id', $item->id)->values()))
            ->sortByDesc(fn (Activity $item) => $item->schedules->max('start_date'))
            ->values();
        $byYear = $students->countBy(fn (User $student) => $student->currentEnrollment?->year_level ?? 0);
        $bySection = $students->countBy(fn (User $student) => $student->currentEnrollment?->sectionId() ?? 0);
        // administrators (system administrators) see no activities nor attendance: no Activities and Analytics tabs
        $admin = Gate::allows('viewAdmin');
        // Analytics tab: the same as a program head's analytics page, for this program only
        $analytics = $admin ? null : $attendance->analytics($attendance->students([$program->id]), $attendance->activities([$program->id]));

        return Inertia::render('Admin/Programs/Show', [
            'program' => ProgramDetailResource::one($program->load('sections')),
            'yearLevels' => [
                ...collect(Enrollment::YEAR_LEVELS)->map(fn (string $label, int $level) => ['level' => $level, 'label' => $label, 'count' => $byYear->get($level, 0)])->values(),
                ['level' => null, 'label' => 'Not enrolled this semester', 'count' => $byYear->get(0, 0)],
            ],
            // divided into sections: each one with how many of its students are in it this semester
            'sections' => $program->has_sections ? $program->sections->map(fn ($section) => [
                'id' => $section->id,
                'year_level' => $section->year_level,
                'name' => $section->name,
                'archived' => $section->archived_at !== null,
                'count' => $bySection->get($section->id, 0),
            ])->values()->all() : [],
            'students' => ProgramStudentResource::many($students),
            'activities' => $admin ? null : ActivitySeriesResource::many($series),
            'programHead' => ProgramHeadResource::one($head),
            'analytics' => $analytics ? [...$analytics, 'analyses' => RollingAverageResource::many($analytics['analyses'])] : null,
            'canManage' => $admin,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Programs/Form', ['program' => null]);
    }

    public function store(ProgramRequest $request): RedirectResponse|JsonResponse
    {
        $program = DB::transaction(function () use ($request) {
            $program = Program::create($request->safe()->only(['program_name', 'abbreviation', 'has_sections']));
            $this->saveSections($program, $request);

            return $program;
        });

        return $this->done(redirect()->route('programs.index'), 'Program created successfully.', ['program' => ProgramResource::one($program)], 201);
    }

    public function edit(Program $program): Response
    {
        ProgramSection::markUse($program->load('sections')->sections);

        return Inertia::render('Admin/Programs/Form', ['program' => ProgramResource::one($program)]);
    }

    public function update(ProgramRequest $request, Program $program): RedirectResponse|JsonResponse
    {
        DB::transaction(function () use ($request, $program) {
            $program->update($request->safe()->only(['program_name', 'abbreviation', 'has_sections']));
            $this->saveSections($program, $request);
        });

        return $this->done(redirect()->route('programs.index'), 'Program updated successfully.', ['program' => ProgramResource::one($program->fresh())]);
    }

    /**
     * Its sections as the form left them (only while it is divided into sections: turned off, they are kept for the
     * students and activities that have them). A saved one left out is removed (ProgramRequest keeps those in use).
     */
    private function saveSections(Program $program, ProgramRequest $request): void
    {
        if (! $program->has_sections) {
            return;
        }
        $sections = collect($request->validated('sections', []));
        $program->sections()->whereKeyNot($sections->pluck('id')->filter()->all())->delete();
        $saved = $program->sections()->get()->keyBy('id');

        foreach ($sections as $section) {
            $old = filled($section['id'] ?? null) ? $saved->get((int) $section['id']) : null;
            // archived: since when (kept when it already was)
            $archived = ! empty($section['archived']) ? ($old?->archived_at ?? now()) : null;
            $values = ['year_level' => (int) $section['year_level'], 'name' => $section['name'], 'archived_at' => $archived];
            $old ? $old->update($values) : $program->sections()->create($values);
        }
    }

    /** Deleted when nothing uses it; otherwise archived, so the users, enrollments and activities keep it. */
    public function destroy(Program $program): RedirectResponse|JsonResponse
    {
        $records = $program->linkedRecordsCount();
        if ($records > 0) {
            $program->update(['archived_at' => $program->archived_at ?? now()]);

            return $this->done(
                redirect()->route('programs.index'),
                "Program archived: {$records} linked ".($records === 1 ? 'record uses' : 'records use').' it, so it is kept for them and no longer offered for new accounts or activities.',
                ['archived' => true],
            );
        }

        $program->delete();

        return $this->done(redirect()->route('programs.index'), 'Program deleted successfully.', ['archived' => false]);
    }

    /** Offers an archived program again for new accounts and activities. */
    public function restore(Program $program): RedirectResponse|JsonResponse
    {
        $program->update(['archived_at' => null]);

        return $this->done(back(), 'Program restored.');
    }
}
