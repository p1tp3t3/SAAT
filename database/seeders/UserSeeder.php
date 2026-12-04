<?php

namespace Database\Seeders;

use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The demo accounts, one per role (password: Password123!). Safe to run again: existing accounts are kept.
 * Needs the roles (RoleSeeder) and the programs (ProgramSeeder) first.
 */
class UserSeeder extends Seeder
{
    public const ACCOUNTS = [
        ['admin@campustrack.test', 'Campus', 'Admin', 'Administrator'],
        ['organizer@campustrack.test', 'Activity', 'Manager', 'Activity Manager'],
        ['participant@campustrack.test', 'Campus', 'Participant', 'Participant'],
        ['programhead@campustrack.test', 'Program', 'Head', 'Program Head'],
    ];

    /** The programs the demo Program Head holds. */
    public const PROGRAM_HEAD_PROGRAMS = ['BSHM', 'BSTM'];

    public function run(): void
    {
        foreach (self::ACCOUNTS as [$email, $firstName, $lastName, $role]) {
            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $firstName.' '.$lastName,
                    'password' => 'Password123!',
                    'email_verified_at' => now(),
                ],
            );

            $user->profile()->firstOrCreate([], [
                'first_name' => $firstName,
                'last_name' => $lastName,
            ]);

            if (! $user->hasRole($role)) {
                $user->addRole($role);
            }

            // a Program Head can hold several programs
            if ($role === 'Program Head' && $user->headedPrograms()->doesntExist()) {
                $user->headedPrograms()->sync(Program::whereIn('abbreviation', self::PROGRAM_HEAD_PROGRAMS)->pluck('id'));
            }
        }
    }
}
