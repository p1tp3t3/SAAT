<?php

namespace Database\Seeders;

use App\Models\Program;
use App\Models\User;
use App\Services\EnrollmentService;
use Illuminate\Database\Seeder;

/**
 * The demo accounts, one per role, and a program head for every program (password: Password123!), each with an ID number (users.id_number) and its name
 * on the profile (the account has no name column). Staff accounts get their role's colour (users.color: the
 * administrator blue, the activity organizer red, a program head one of their own). Safe to run again: existing
 * accounts are kept (one without a colour gets it).
 * Needs the roles (RoleSeeder) and the programs (ProgramSeeder) first.
 */
class UserSeeder extends Seeder
{
    /** [email, first name, last name, role, ID number] */
    public const ACCOUNTS = [
        ['admin@campustrack.test', 'Campus', 'Admin', 'Administrator', 'EMP-0001'],
        ['organizer@campustrack.test', 'Activity', 'Organizer', 'Activity Organizer', 'EMP-0002'],
        ['participant@campustrack.test', 'Campus', 'Student', 'Student', '2026-10000'], // past the students' numbers (StudentSeeder: 1-100)
        ['programhead@campustrack.test', 'Program', 'Head', 'Program Head', 'EMP-0003'],
        // a program head for each of the other programs
        ['programhead.beed@campustrack.test', 'BEED', 'Head', 'Program Head', 'EMP-0004'],
        ['programhead.blis@campustrack.test', 'BLIS', 'Head', 'Program Head', 'EMP-0005'],
        ['programhead.bsit@campustrack.test', 'BSIT', 'Head', 'Program Head', 'EMP-0006'],
        ['programhead.bsn@campustrack.test', 'BSN', 'Head', 'Program Head', 'EMP-0007'],
        ['programhead.bsba@campustrack.test', 'BSBA', 'Head', 'Program Head', 'EMP-0008'],
    ];

    /** The demo student's program and year level (every student has a program: their enrollment in the current semester). */
    private const STUDENT_PROGRAM = ['BSIT', 1];

    /** The programs each demo Program Head holds (each program head also has a colour of their own). */
    public const PROGRAM_HEAD_PROGRAMS = [
        'programhead@campustrack.test' => ['BSHM', 'BSTM'],
        'programhead.beed@campustrack.test' => ['BEED'],
        'programhead.blis@campustrack.test' => ['BLIS'],
        'programhead.bsit@campustrack.test' => ['BSIT'],
        'programhead.bsn@campustrack.test' => ['BSN'],
        'programhead.bsba@campustrack.test' => ['BSBA'],
    ];

    public function run(): void
    {
        foreach (self::ACCOUNTS as [$email, $firstName, $lastName, $role, $idNumber]) {
            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'id_number' => $idNumber,
                    'password' => 'Password123!',
                    'activate' => true,
                    'email_verified_at' => now(),
                    // the demo accounts set up their account on their first sign-in (the tests use them as set up)
                    'already_updated_profile' => app()->environment('testing'),
                    'already_updated_password' => app()->environment('testing'),
                ],
            );

            // an account seeded before it had an ID number gets it
            if ($user->id_number === null && User::where('id_number', $idNumber)->doesntExist()) {
                $user->update(['id_number' => $idNumber]);
            }

            $user->profile()->firstOrCreate([], [
                'first_name' => $firstName,
                'last_name' => $lastName,
            ]);

            if (! $user->hasRole($role)) {
                $user->addRole($role);
            }

            // the colour of the activities they create on the calendar (staff only)
            if ($user->color === null && ($color = User::suggestedColor($role, $user->id))) {
                $user->update(['color' => $color]);
            }

            // a Program Head can hold several programs
            if ($role === 'Program Head' && $user->headedPrograms()->doesntExist()) {
                $user->headedPrograms()->sync(Program::whereIn('abbreviation', self::PROGRAM_HEAD_PROGRAMS[$email] ?? [])->pluck('id'));
            }

            // a student has a program
            if ($role === 'Student' && $user->enrollments()->doesntExist() && ($program = Program::where('abbreviation', self::STUDENT_PROGRAM[0])->value('id'))) {
                app(EnrollmentService::class)->enrollCurrent($user, $program, self::STUDENT_PROGRAM[1]);
            }
        }
    }
}
