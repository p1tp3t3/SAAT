<?php

namespace Database\Seeders;

use App\Models\Program;
use Illuminate\Database\Seeder;

/**
 * The default academic programs. Safe to run again: existing programs (matched by abbreviation) are left as they are.
 */
class ProgramSeeder extends Seeder
{
    public const PROGRAMS = [
        'BSIT' => 'Bachelor of Science in Information Technology',
        'BEED' => 'Bachelor of Elementary Education',
        'BLIS' => 'Bachelor of Library and Information Science',
        'BSN' => 'Bachelor of Science in Nursing',
        'BSHM' => 'Bachelor of Science in Hospitality Management',
        'BSTM' => 'Bachelor of Science in Tourism Management',
        'BSBA' => 'Bachelor of Science in Business Administration',
    ];

    public function run(): void
    {
        foreach (self::PROGRAMS as $abbreviation => $name) {
            Program::firstOrCreate(['abbreviation' => $abbreviation], ['program_name' => $name]);
        }
    }
}
