<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Attendance of the test students (StudentSeeder) at the completed test activities (ActivitySeeder);
 * runs those two first when needed.
 *
 * Realistic patterns for the rolling-average analyses: each student has a habit (lower in higher year
 * levels, nudged by program), and an absence makes the next one more likely.
 * Like the real system, only check-ins are stored (present); a missed activity has no record.
 * Attendance is per day: an activity of several days gets one record per day the student came.
 *
 *   php artisan db:seed --class=StudentAttendanceSeeder
 *
 * Same records on every run (fixed seed); skipped when the test students already have attendance.
 */
class StudentAttendanceSeeder extends Seeder
{
    private const SEED = 42;

    /** year level -> average chance of attending */
    private const YEAR_HABIT = [1 => 0.86, 2 => 0.82, 3 => 0.77, 4 => 0.72];

    /** program -> change to the habit */
    private const PROGRAM_EFFECT = ['BSIT' => 0.0, 'BEED' => 0.03, 'BLIS' => 0.02, 'BSN' => 0.05, 'BSHM' => -0.04, 'BSTM' => -0.03, 'BSBA' => -0.01];

    private const HABIT_SPREAD = 0.15; // how much students differ from their year level's average

    private const DRIFT = 0.02; // per activity: some students improve, some decline

    private const AFTER_ONE_ABSENCE = -0.12;

    private const AFTER_TWO_ABSENCES = -0.22;

    public function run(): void
    {
        $this->call([StudentSeeder::class, ActivitySeeder::class]);

        $students = User::where('email', 'like', 'student%@campustrack.test')
            ->with(['program', 'userProgram', 'currentEnrollment'])
            ->orderBy('email')
            ->get();
        $activities = Activity::whereHas('schedules', fn ($days) => $days->where('qr_code', 'like', ActivitySeeder::QR_PREFIX.'%'))
            ->status('completed')
            ->with('schedules')
            ->orderByStart()
            ->get();

        if (Attendance::whereIn('user_id', $students->pluck('id'))->exists()) {
            $this->command?->warn('StudentAttendanceSeeder: the test students already have attendance, skipped.');

            return;
        }

        mt_srand(self::SEED);
        $rows = [];
        $now = now();

        foreach ($students as $student) {
            $yearLevel = $student->currentEnrollment?->year_level ?? 1;
            $habit = $this->clamp(self::YEAR_HABIT[$yearLevel] + (self::PROGRAM_EFFECT[$student->program?->abbreviation] ?? 0) + $this->normal() * self::HABIT_SPREAD);
            $drift = $this->normal() * self::DRIFT;
            $streak = 0; // absences in a row

            foreach ($activities as $activity) {
                if (! $activity->isEligibleFor($student)) {
                    continue;
                }

                // each day is its own check-in
                foreach ($activity->days() as $day) {
                    $chance = $this->clamp($habit + ($streak >= 2 ? self::AFTER_TWO_ABSENCES : ($streak === 1 ? self::AFTER_ONE_ABSENCE : 0)));
                    $habit = $this->clamp($habit + $drift);

                    if ($this->random() >= $chance) {
                        $streak++;

                        continue; // missed: no record, like the real system
                    }
                    $streak = 0;

                    $rows[] = $this->checkIn($student, $activity, $day, $now);
                }
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            Attendance::insert($chunk);
        }

        $this->command?->info(sprintf(
            'StudentAttendanceSeeder: %d check-ins for %d students at %d completed activities (%d activity days).',
            count($rows),
            $students->count(),
            $activities->count(),
            $activities->sum(fn (Activity $activity) => $activity->dayCount())
        ));
    }

    /** One day's check-in (from 15 minutes before the start to 40 after; everyone who checks in is present); most also check out. */
    private function checkIn(User $student, Activity $activity, ActivitySchedule $day, $now): array
    {
        // most time in around the start; about 1 in 5 more than 15 minutes after it (late)
        $checkIn = CarbonImmutable::parse($day->starts_at)->addMinutes($this->random() < 0.8 ? mt_rand(-15, 15) : mt_rand(16, 40));
        // check-in always verifies the location: near the day's own pin
        $geofence = $day->hasPin();

        return [
            'activity_id' => $activity->id,
            'user_id' => $student->id,
            'attendance_date' => $day->dateString(),
            'check_in_time' => $checkIn,
            'check_out_time' => $this->random() < 0.9 ? CarbonImmutable::parse($day->ends_at)->addMinutes(mt_rand(0, 15)) : null,
            // late when more than 15 minutes after the start (the same rule as a real Time In)
            'status' => $checkIn->gt(CarbonImmutable::parse($day->starts_at)->addMinutes(Attendance::LATE_AFTER_MINUTES)) ? 'late' : 'present',
            'latitude' => $geofence ? round($day->latitude + mt_rand(-40, 40) / 100000, 7) : null,
            'longitude' => $geofence ? round($day->longitude + mt_rand(-40, 40) / 100000, 7) : null,
            'accuracy' => $geofence ? round(mt_rand(400, 2500) / 100, 2) : null,
            'distance_from_event' => $geofence ? round(mt_rand(300, 9000) / 100, 2) : null,
            'verification_method' => $geofence ? 'geofence' : 'manual',
            'marked_at' => $checkIn,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function random(): float
    {
        return mt_rand() / mt_getrandmax();
    }

    /** Standard normal (Box-Muller). */
    private function normal(): float
    {
        return sqrt(-2 * log(max(1e-12, $this->random()))) * cos(2 * M_PI * $this->random());
    }

    private function clamp(float $value): float
    {
        return max(0.02, min(0.98, $value));
    }
}
