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
    public function enroll(User $student, Semester $semester, int $programId, ?int $yearLevel, string $status = 'enrolled'): Enrollment
    {
        return DB::transaction(function () use ($student, $semester, $programId, $yearLevel, $status) {
            $enrollment = Enrollment::updateOrCreate(
                ['user_id' => $student->id, 'semester_id' => $semester->id],
                ['program_id' => $programId, 'year_level' => $yearLevel, 'status' => $status],
            );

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
