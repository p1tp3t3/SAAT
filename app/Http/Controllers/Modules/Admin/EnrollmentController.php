<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\StoreEnrollmentRequest;
use App\Models\Enrollment;
use App\Models\Semester;
use App\Models\User;
use App\Services\EnrollmentService;
use Illuminate\Http\RedirectResponse;

/**
 * A student's enrollment per semester (program + year level), from their details page.
 */
class EnrollmentController extends Controller
{
    /** Adds the enrollment for a semester, or updates it when the student already has one there. */
    public function store(StoreEnrollmentRequest $request, User $user, EnrollmentService $enrollments): RedirectResponse
    {
        abort_unless($user->hasRole('Participant'), 422, 'Only participants are enrolled.');

        $data = $request->validated();

        $semester = Semester::with('schoolYear')->findOrFail($data['semester_id']);
        $enrollments->enroll($user, $semester, (int) $data['program_id'], (int) $data['year_level'], $data['status']);

        return back()->with('success', "Enrollment for {$semester->label()} saved.");
    }

    /** Removes one semester from the student's history (their current program is left as it is). */
    public function destroy(User $user, Enrollment $enrollment): RedirectResponse
    {
        abort_unless($enrollment->user_id === $user->id, 404);

        $enrollment->delete();

        return back()->with('success', 'Enrollment removed.');
    }
}
