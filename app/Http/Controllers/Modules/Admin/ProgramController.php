<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\ProgramRequest;
use App\Http\Resources\Modules\Admin\ProgramListResource;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Models\Program;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProgramController extends Controller
{
    /** ?view=archived: the archived programs (they can be restored). */
    public function index(Request $request): Response
    {
        $view = $request->query('view') === 'archived' ? 'archived' : 'active';

        $programs = Program::withCount('users')
            ->when($view === 'archived', fn ($query) => $query->archived(), fn ($query) => $query->notArchived())
            ->orderBy('abbreviation')
            ->get();

        return Inertia::render('Admin/Programs/Index', [
            'programs' => ProgramListResource::many($programs),
            'view' => $view,
            'archivedCount' => Program::archived()->count(),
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
