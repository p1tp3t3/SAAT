<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\ProgramSection;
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
     * sectionId: their section in it (null: none; false: as it was). A section that is not of its program and year level
     * (e.g. they moved up) is taken off.
     */
    public function enroll(User $student, Semester $semester, int $programId, ?int $yearLevel, string $status = 'enrolled', bool $add = false, int|false|null $sectionId = false): Enrollment
    {
        return DB::transaction(function () use ($student, $semester, $programId, $yearLevel, $status, $add, $sectionId) {
            $values = ['program_id' => $programId, 'year_level' => $yearLevel, 'status' => $status];
            $existing = $add ? null : Enrollment::where('user_id', $student->id)->where('semester_id', $semester->id)->latest('id')->first();
            $enrollment = $existing
                ? tap($existing)->update($values)
                : Enrollment::create(['user_id' => $student->id, 'semester_id' => $semester->id, ...$values]);

            $this->place($enrollment, $sectionId === false ? $enrollment->sectionId() : $sectionId);
            $student->forgetProgram();

            return $enrollment;
        });
    }

    /** Puts the enrollment in a section of its program and year level (anything else, or null: in none). */
    private function place(Enrollment $enrollment, ?int $sectionId): void
    {
        $fits = $sectionId !== null && ProgramSection::query()->whereKey($sectionId)
            ->where('program_id', $enrollment->program_id)
            ->where('year_level', $enrollment->year_level)
            ->exists();

        $enrollment->update(['program_section_id' => $fits ? $sectionId : null]);
        $enrollment->unsetRelation('section');
    }

    /**
     * Enrolls in the current semester when there is one (from the user form and the import), in a section (see enroll).
     * Returns null only when there is no school year at all.
     */
    public function enrollCurrent(User $student, int $programId, ?int $yearLevel, int|false|null $sectionId = false): ?Enrollment
    {
        $semester = Semester::current();

        return $semester ? $this->enroll($student, $semester, $programId, $yearLevel, sectionId: $sectionId) : null;
    }
}
