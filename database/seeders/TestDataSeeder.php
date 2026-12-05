<?php

namespace Database\Seeders;

use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Fake accounts for local testing: php artisan db:seed --class=TestDataSeeder
 * All passwords are "password"; emails end in @example.com.
 */
class TestDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        $program = Program::firstOrCreate(
            ['abbreviation' => 'BSIT'],
            ['program_name' => 'Bachelor of Science in Information Technology'],
        );

        User::factory()->count(2)->admin()->create();
        User::factory()->count(5)->organizer()->create();
        User::factory()->count(40)->participant()->inProgram($program)->create();
    }
}
