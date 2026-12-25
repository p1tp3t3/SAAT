<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\StoreEnrollmentRequest;
use App\Models\Semester;
use App\Models\User;
use App\Services\EnrollmentService;
use Illuminate\Http\RedirectResponse;

/**
 * A student's enrollment per semester (program + year level), from their details page.
 */
class EnrollmentController extends Controller
{
    /** Adds an enrollment in the current semester, also when they have one there (a student who shifts). Enrollments are only added. */
    public function store(StoreEnrollmentRequest $request, User $user, EnrollmentService $enrollments): RedirectResponse
    {
        abort_unless($user->hasRole('Student'), 422, 'Only students are enrolled.');

        $data = $request->validated();

        $semester = Semester::with('schoolYear')->findOrFail($data['semester_id']);
        $enrollments->enroll($user, $semester, (int) $data['program_id'], (int) $data['year_level'], $data['status'] ?? 'enrolled', add: true, sectionId: isset($data['section_id']) ? (int) $data['section_id'] : null);

        return back()->with('success', "Enrollment for {$semester->label()} saved.");
    }
}
