<?php

namespace Database\Seeders;

use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use App\Services\EnrollmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * 100 test student accounts (Students), spread over the seven default programs and the four year levels,
 * each enrolled in the current semester. BSN is divided into sections (A and B in each year level): its students are
 * put in them in turn.
 *
 *   php artisan db:seed --class=StudentSeeder
 *
 * Accounts: student0001@campustrack.test ... student0100@campustrack.test (password: their starting one, "{ID number}-{LAST NAME}",
 * e.g. 2026-00001-SMITH; Password123! for the one already set up, SET_UP), each with
 * an ID number (users.id_number: the year they entered and their number, e.g. 2024-00012) and their name on the profile.
 * Same names on every run (fixed seed); students that already exist are skipped.
 */
class StudentSeeder extends Seeder
{
    public const COUNT = 100;

    public const EMAIL = 'student%04d@campustrack.test';

    public const PASSWORD = 'Password123!';

    /** Demo students already set up (student0028); every other one sets up their account on their first sign-in. */
    public const SET_UP = [28];

    /** "2024-00012": the year the student entered (from their year level) and their number. */
    public const ID_NUMBER = '%d-%05d';

    private const SEED = 42;

    /** Order the students are spread over (100 / 7: the first two get 15, the rest 14). */
    private const PROGRAMS = ['BSIT', 'BSN', 'BEED', 'BLIS', 'BSHM', 'BSTM', 'BSBA'];

    /** The program divided into sections, and the sections of each of its year levels. */
    private const SECTIONED = 'BSN';

    private const SECTIONS = ['A', 'B'];

    public function run(EnrollmentService $enrollments): void
    {
        $semester = Semester::current();
        $programs = Program::whereIn('abbreviation', self::PROGRAMS)->get()->keyBy('abbreviation');

        if (! $semester || $programs->count() !== count(self::PROGRAMS)) {
            $this->command?->error('StudentSeeder needs the roles, the default programs and a current semester (run DatabaseSeeder first).');

            return;
        }

        // its sections, by year level: [1 => [id of A, id of B], ...]
        $sectioned = $programs[self::SECTIONED];
        $sectioned->update(['has_sections' => true]);
        $sections = collect(range(1, 4))->mapWithKeys(fn (int $level) => [$level => collect(self::SECTIONS)
            ->map(fn (string $name) => $sectioned->sections()->firstOrCreate(['year_level' => $level, 'name' => $name])->id)
            ->all()])->all();
        $placed = [];

        fake()->seed(self::SEED);
        $password = Hash::make(self::PASSWORD);
        $created = 0;

        for ($number = 1; $number <= self::COUNT; $number++) {
            // the same name for the same number on every run
            $first = fake()->firstName();
            $last = fake()->lastName();
            $email = sprintf(self::EMAIL, $number);

            if (User::where('email', $email)->exists()) {
                continue;
            }

            $program = $programs[self::PROGRAMS[($number - 1) % count(self::PROGRAMS)]];
            $yearLevel = intdiv($number - 1, count(self::PROGRAMS)) % 4 + 1;

            $user = User::create([
                'email' => $email,
                // a 1st year entered this school year, a 4th year three years before
                'id_number' => sprintf(self::ID_NUMBER, $semester->schoolYear->start_date->year - ($yearLevel - 1), $number),
                // set up: the demo password; the others the starting one, "{ID number}-{LAST NAME}" (below)
                'password' => $password,
                'activate' => true,
                'email_verified_at' => now(),
                // the first sign-in's account setup: every demo student but SET_UP does it
                'already_updated_profile' => in_array($number, self::SET_UP, true),
                'already_updated_password' => in_array($number, self::SET_UP, true),
            ]);
            $user->profile()->create(['first_name' => $first, 'last_name' => $last]);
            if (! in_array($number, self::SET_UP, true)) {
                $user->update(['password' => $user->resetPassword()]);
            }
            $user->addRole('Student');
            // in a program with sections: A, B, A, ... in each year level
            $section = $program->is($sectioned) ? $sections[$yearLevel][($placed[$yearLevel] = ($placed[$yearLevel] ?? -1) + 1) % count(self::SECTIONS)] : null;
            $enrollments->enroll($user, $semester, $program->id, $yearLevel, sectionId: $section);
            $created++;
        }

        $this->command?->info($created ? "StudentSeeder: created {$created} students." : 'StudentSeeder: the students already exist.');
    }
}
