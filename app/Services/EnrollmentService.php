<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Enrolls students per semester. A student's program now is the one of their newest enrollment (User::program).
 */
class EnrollmentService
{
    /**
     * add: a new enrollment even when they have one in the semester (a student who shifts: the newest one is their program now);
     * otherwise their newest enrollment in the semester is changed (made when they have none).
     */
    public function enroll(User $student, Semester $semester, int $programId, ?int $yearLevel, string $status = 'enrolled', bool $add = false): Enrollment
    {
        return DB::transaction(function () use ($student, $semester, $programId, $yearLevel, $status, $add) {
            $values = ['program_id' => $programId, 'year_level' => $yearLevel, 'status' => $status];
            $existing = $add ? null : Enrollment::where('user_id', $student->id)->where('semester_id', $semester->id)->latest('id')->first();
            $enrollment = $existing
                ? tap($existing)->update($values)
                : Enrollment::create(['user_id' => $student->id, 'semester_id' => $semester->id, ...$values]);

            $student->forgetProgram();

            return $enrollment;
        });
    }

    /**
     * Enrolls in the current semester when there is one (from the user form and the import).
     * Returns null only when there is no school year at all.
     */
    public function enrollCurrent(User $student, int $programId, ?int $yearLevel): ?Enrollment
    {
        $semester = Semester::current();

        return $semester ? $this->enroll($student, $semester, $programId, $yearLevel) : null;
    }
}
