<?php

namespace Database\Seeders;

use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Fake accounts for local testing: php artisan db:seed --class=TestDataSeeder
 *
 * The system has one administrator and one activity organizer (they have no account page of their own): those are
 * the demo accounts (UserSeeder), never made here. Only program heads and students are added, which do have one.
 * Passwords are "password"; emails end in @example.com.
 */
class TestDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RoleSeeder::class, ProgramSeeder::class, UserSeeder::class]);

        $program = Program::firstOrCreate(
            ['abbreviation' => 'BSIT'],
            ['program_name' => 'Bachelor of Science in Information Technology'],
        );

        // program heads, each heading one program
        Program::query()->notArchived()->where('id', '!=', $program->id)->orderBy('abbreviation')->limit(2)->get()
            ->each(fn (Program $headed) => User::factory()->programHead()->create()->headedPrograms()->sync([$headed->id]));

        User::factory()->count(40)->participant()->inProgram($program)->create();
    }
}
