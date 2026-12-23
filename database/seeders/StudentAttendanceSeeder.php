<?php

namespace Database\Seeders;

use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\User;
use App\Support\ActivityFiles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Attendance of the test students (StudentSeeder) at the completed test activities (ActivitySeeder);
 * runs those two first when needed.
 *
 * Realistic patterns for the rolling-average analyses: each student has a habit (lower in higher year
 * levels, nudged by program), and an absence makes the next one more likely.
 * Like the real system, only check-ins are stored (present); a missed activity has no record.
 * Attendance is per day: an activity of several days gets one record per day the student came.
 * Each check-in has its Time In photo (and Time Out photo when the student timed out) and the student's confirmation
 * that they were there, like a real one: sample photos drawn here (an illustrated half-body figure in front of the
 * venue, stamped "Sample photo"), one figure per student, in each activity's photo folder (see the PDF reports).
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

    /** How many different sample figures there are (each student always has the same one). */
    public const SAMPLE_FIGURES = 12;

    public function run(): void
    {
        $this->call([StudentSeeder::class, ActivitySeeder::class]);

        $students = User::where('email', 'like', 'student%@campustrack.test')
            ->with(['program', 'latestEnrollment', 'currentEnrollment'])
            ->orderBy('email')
            ->get();
        $activities = ActivitySchedule::whereHas('activityDays', fn ($days) => $days->where('qr_code', 'like', ActivitySeeder::QR_PREFIX.'%'))
            ->status('completed')
            ->with('activityDays')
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
                    // (the day can have its own students)
                    if (! $activity->isEligibleOn($student, $day)) {
                        continue;
                    }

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

        $this->drawSamplePhotos($activities, collect($rows));

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('attendances')->insert(array_column($chunk, 'attendance'));
        }
        // their Time In and Time Out (attendance_marks)
        $ids = DB::table('attendances')->whereIn('user_id', $students->pluck('id'))->get(['id', 'activity_day_id', 'user_id'])
            ->mapWithKeys(fn ($record) => [$record->activity_day_id.'|'.$record->user_id => $record->id]);
        $marks = collect($rows)->flatMap(fn (array $row) => collect($row['marks'])->map(fn (array $mark) => [
            'attendance_id' => $ids[$row['attendance']['activity_day_id'].'|'.$row['attendance']['user_id']],
            ...$mark,
            'created_at' => $now,
            'updated_at' => $now,
        ]));
        foreach ($marks->chunk(500) as $chunk) {
            DB::table('attendance_marks')->insert($chunk->values()->all());
        }

        $this->command?->info(sprintf(
            'StudentAttendanceSeeder: %d check-ins for %d students at %d completed activities (%d activity days).',
            count($rows),
            $students->count(),
            $activities->count(),
            $activities->sum(fn (ActivitySchedule $activity) => $activity->dayCount())
        ));
    }

    /**
     * One day's check-in (from 15 minutes before the start to 15 after it, when Time In closes); most also check out:
     * [activity_id, attendance (its row), marks (the rows of its Time In and Time Out)].
     */
    private function checkIn(User $student, ActivitySchedule $activity, ActivityDay $day, $now): array
    {
        // most time in before the start; about 1 in 5 in the 15 minutes from it (late)
        $checkIn = CarbonImmutable::parse($day->starts_at)->addMinutes($this->random() < 0.8 ? mt_rand(-15, -1) : mt_rand(0, Attendance::LATE_MINUTES));
        // check-in always verifies the location: near the day's own pin
        $geofence = $day->hasPin();
        $checkOut = $this->random() < 0.9 ? CarbonImmutable::parse($day->ends_at)->addMinutes(mt_rand(0, 15)) : null;
        $figure = $student->id % self::SAMPLE_FIGURES;

        return [
            'activity_id' => $activity->id,
            'attendance' => [
                'activity_day_id' => $day->id,
                'user_id' => $student->id,
                // (the same rule as a real Time In)
                'status' => Attendance::timeInStatus($day, $checkIn),
                'latitude' => $geofence ? round($day->latitude + mt_rand(-40, 40) / 100000, 7) : null,
                'longitude' => $geofence ? round($day->longitude + mt_rand(-40, 40) / 100000, 7) : null,
                'accuracy' => $geofence ? round(mt_rand(400, 2500) / 100, 2) : null,
                'distance_from_event' => $geofence ? round(mt_rand(300, 9000) / 100, 2) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            // the photos and the confirmation (ticked under the photo) of the Time In, and of the Time Out
            'marks' => array_filter([
                ['type' => 'in', 'marked_at' => $checkIn, 'face_photo' => self::samplePhoto('in', $figure), 'agreed_at' => $checkIn],
                $checkOut ? ['type' => 'out', 'marked_at' => $checkOut, 'face_photo' => self::samplePhoto('out', $figure), 'agreed_at' => $checkOut] : null,
            ]),
        ];
    }

    /** A sample photo's file name (type: in | out), in its activity's folder (ActivityFiles). */
    public static function samplePhoto(string $type, int $figure): string
    {
        return sprintf('sample-%s-%02d.jpg', $type, $figure + 1);
    }

    /**
     * Draws the sample photos and puts those its check-ins use in each activity's folder: for each figure, a Time In photo in the
     * venue by day and a Time Out photo by evening light, 360 x 480 like the half-body portraits students take.
     */
    private function drawSamplePhotos(Collection $activities, Collection $rows): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->command?->warn('StudentAttendanceSeeder: the GD extension is missing, so the check-ins have no sample photos.');

            return;
        }

        $disk = Storage::disk('local');
        $used = $rows->groupBy('activity_id')->map(fn (Collection $checkIns) => $checkIns->flatMap(fn (array $row) => array_column($row['marks'], 'face_photo'))->filter()->unique());
        $folders = $activities->mapWithKeys(fn (ActivitySchedule $activity) => [$activity->id => ActivityFiles::logs($activity)]);
        foreach (['in', 'out'] as $type) {
            for ($figure = 0; $figure < self::SAMPLE_FIGURES; $figure++) {
                $photo = $this->drawPhoto($type, $figure);
                $name = self::samplePhoto($type, $figure);
                foreach ($used->filter(fn (Collection $names) => $names->contains($name))->keys() as $id) {
                    $disk->put($folders[$id].'/'.$name, $photo);
                }
            }
        }
    }

    /** One sample photo (JPEG bytes): the venue behind, the student's head and shoulders, the stamp at the bottom. */
    private function drawPhoto(string $type, int $figure): string
    {
        [$width, $height] = [360, 480];
        $image = imagecreatetruecolor($width, $height);
        $rgb = fn (array $color, int $alpha = 0) => imagecolorallocatealpha($image, $color[0], $color[1], $color[2], $alpha);
        $evening = $type === 'out';

        // the venue: a wall (one of three halls), its floor, and the event banner
        $walls = $evening ? [[52, 60, 92], [70, 52, 78], [44, 72, 80]] : [[214, 226, 240], [236, 226, 206], [214, 236, 222]];
        $wall = $walls[$figure % 3];
        for ($y = 0; $y < $height; $y++) {
            $shade = 1 - $y / $height * 0.25;
            imageline($image, 0, $y, $width, $y, $rgb([(int) ($wall[0] * $shade), (int) ($wall[1] * $shade), (int) ($wall[2] * $shade)]));
        }
        imagefilledrectangle($image, 0, (int) ($height * 0.72), $width, $height, $rgb($evening ? [38, 34, 44] : [150, 120, 92]));
        imagefilledrectangle($image, 40, 34, $width - 40, 88, $rgb($evening ? [120, 30, 40] : [28, 78, 160]));
        imagestring($image, 5, 112, 44, 'CAMPUS EVENT', $rgb([255, 255, 255]));
        imagestring($image, 3, 116, 64, $evening ? 'Thank you!' : 'Welcome, students', $rgb([235, 235, 235]));
        // by evening, the hall's lights
        if ($evening) {
            foreach ([40, 120, 240, 320] as $x) {
                imagefilledellipse($image, $x, 120, 18, 18, $rgb([255, 214, 120]));
                imagefilledellipse($image, $x, 120, 40, 40, $rgb([255, 214, 120], 100));
            }
        }

        // the student: shirt, neck, head, hair, face
        $skins = [[241, 204, 170], [224, 172, 128], [198, 142, 100], [160, 108, 72], [120, 80, 56], [232, 190, 150]];
        $shirts = [[37, 99, 235], [220, 38, 38], [22, 163, 74], [234, 179, 8], [124, 58, 237], [15, 118, 110], [236, 72, 153], [71, 85, 105]];
        $hairs = [[30, 24, 20], [70, 44, 28], [20, 20, 24], [110, 72, 40]];
        $skin = $rgb($skins[$figure % count($skins)]);
        $shirt = $shirts[($figure * 5) % count($shirts)];
        $hair = $rgb($hairs[$figure % count($hairs)]);

        imagefilledellipse($image, 180, 500, 330, 300, $rgb($shirt));
        imagefilledpolygon($image, [150, 330, 210, 330, 180, 372], $rgb([(int) ($shirt[0] * 0.7), (int) ($shirt[1] * 0.7), (int) ($shirt[2] * 0.7)]));
        imagefilledrectangle($image, 158, 290, 202, 340, $skin);
        imagefilledellipse($image, 180, 228, 128, 152, $hair);
        imagefilledellipse($image, 180, 240, 112, 138, $skin);
        // long hair for some, a fringe for the rest
        if ($figure % 2) {
            imagefilledrectangle($image, 116, 220, 128, 320, $hair);
            imagefilledrectangle($image, 232, 220, 244, 320, $hair);
        }
        imagefilledellipse($image, 180, 186, 112, 46, $hair);
        $dark = $rgb([40, 32, 30]);
        imagefilledellipse($image, 158, 240, 12, 12, $dark);
        imagefilledellipse($image, 202, 240, 12, 12, $dark);
        imagesetthickness($image, 3);
        imagearc($image, 180, 270, 40, 22, 20, 160, $rgb([150, 60, 60]));
        imagesetthickness($image, 1);

        // the stamp, like the one written on a real photo
        imagefilledrectangle($image, 14, $height - 44, $width - 14, $height - 14, $rgb([15, 23, 42], 50));
        imagestring($image, 4, 26, $height - 37, 'Sample photo - '.($evening ? 'Time Out' : 'Time In'), $rgb([255, 255, 255]));

        ob_start();
        imagejpeg($image, null, 82);

        return (string) ob_get_clean();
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
