<?php

namespace Database\Seeders;

use App\Models\Program;
use App\Models\ReportFilter;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Saved report filters (Generate Report) for the demo staff accounts (UserSeeder): a few of each type of report they can
 * make, over this semester, this school year or the last 30 days.
 *
 *   php artisan db:seed --class=ReportFilterSeeder
 *
 * Kept by name: running it again adds nothing.
 */
class ReportFilterSeeder extends Seeder
{
    public function run(): void
    {
        $semester = Semester::current();
        $year = $semester?->schoolYear ?? SchoolYear::query()->latest('start_date')->first();
        if (! $year) {
            $this->command?->warn('No school year yet: run the SchoolYearSeeder first.');

            return;
        }

        $term = ['period' => 'term', 'school_year_id' => $semester ? null : $year->id, 'semester_id' => $semester?->id];
        $wholeYear = ['period' => 'term', 'school_year_id' => $year->id, 'semester_id' => null];
        $lastMonth = ['period' => 'dates', 'date_from' => now()->subDays(30)->toDateString(), 'date_to' => now()->toDateString()];
        $program = fn (string $abbreviation) => Program::where('abbreviation', $abbreviation)->value('id');

        $filters = [
            'admin@campustrack.test' => [
                ['All accounts - this semester', 'users', $term],
                ['BSIT 1st year students', 'users', [...$wholeYear, 'role' => 'Student', 'program_id' => $program('BSIT'), 'year_level' => 1]],
                ['Program heads', 'users', [...$wholeYear, 'role' => 'Program Head']],
                ['Activity logs - last 30 days', 'logs', $lastMonth],
                ['Students\' activity logs - this semester', 'logs', [...$term, 'role' => 'Student']],
            ],
            'organizer@campustrack.test' => [
                ['Attendance - this semester', 'attendance', $term],
                ['BSIT attendance - last 30 days', 'attendance', [...$lastMonth, 'program_id' => $program('BSIT')]],
                ['Activities - school year', 'activities', $wholeYear],
                ['Students - this semester', 'students', $term],
                ['Analytics - this semester', 'analytics', $term],
            ],
            'programhead@campustrack.test' => [
                ['BSHM attendance - this semester', 'attendance', [...$term, 'program_id' => $program('BSHM')]],
                ['BSTM students - school year', 'students', [...$wholeYear, 'program_id' => $program('BSTM')]],
                ['Analytics - last 30 days', 'analytics', $lastMonth],
            ],
        ];

        $made = 0;
        foreach ($filters as $email => $list) {
            $user = User::where('email', $email)->first();
            if (! $user) {
                continue;
            }

            foreach ($list as [$name, $type, $values]) {
                $filter = ReportFilter::firstOrCreate(['user_id' => $user->id, 'name' => $name], ['type' => $type, ...$values]);
                $made += $filter->wasRecentlyCreated ? 1 : 0;
            }
        }

        $this->command?->info("Seeded {$made} report filter(s).");
    }
}
