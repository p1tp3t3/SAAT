<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\UpdateSemestersRequest;
use App\Http\Resources\Modules\Admin\SchoolYearResource;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Services\SchoolYearService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The list of school years. They are created automatically (the next one once the current one ends);
 * the administrator only edits the dates of their 1st and 2nd semesters.
 */
class SchoolYearController extends Controller
{
    public function index(SchoolYearService $schoolYears): Response
    {
        $schoolYears->ensureCurrent();

        $currentId = Semester::current()?->id;
        $years = SchoolYear::query()
            ->with(['semesters' => fn ($query) => $query->withCount('enrollments')])
            ->orderByDesc('start_date')
            ->get();

        return Inertia::render('Admin/SchoolYears/Index', [
            'schoolYears' => SchoolYearResource::many($years, $currentId),
            'current' => Semester::current()?->label(),
        ]);
    }

    /** Edits the dates of the school year's 1st and 2nd semesters. */
    public function updateSemesters(UpdateSemestersRequest $request, SchoolYear $schoolYear, SchoolYearService $schoolYears): RedirectResponse
    {
        $data = $request->validated();

        $errors = $schoolYears->updateSemesters($schoolYear, $data['first_start'], $data['first_end'], $data['second_start'], $data['second_end']);
        if ($errors !== []) {
            return back()->withErrors($errors);
        }

        return back()->with('success', "Semester dates of SY {$schoolYear->name} saved.");
    }
}
