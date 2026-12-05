<?php

namespace Database\Seeders;

use App\Models\SchoolYear;
use Illuminate\Database\Seeder;

/**
 * The first school year, SY 2026-2027, with its two semesters (1st: Aug-Dec 2026, 2nd: Jan-May 2027). Later school
 * years are added on their own (SchoolYearService). Safe to run again: an existing one is kept.
 */
class SchoolYearSeeder extends Seeder
{
    public function run(): void
    {
        $year = SchoolYear::firstOrCreate(['name' => '2026-2027'], ['start_date' => '2026-08-01', 'end_date' => '2027-05-31']);

        $year->semesters()->firstOrCreate(['term' => 'first'], ['start_date' => '2026-08-01', 'end_date' => '2026-12-31']);
        $year->semesters()->firstOrCreate(['term' => 'second'], ['start_date' => '2027-01-01', 'end_date' => '2027-05-31']);
    }
}
