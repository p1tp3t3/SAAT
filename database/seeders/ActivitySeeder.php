<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * 26 test activities with 31 schedules: 20 held this semester so far, and 6 upcoming ones. They are reusable: a title listed again
 * (in COMPLETED or AGAIN) is another schedule of the same activity, e.g. the Clean-Up Drive is held three times. One is no longer
 * used (ARCHIVED).
 * Most are for all programs; some are for specific programs or year levels; some use the geofence.
 * Each has its schedule (activity_days): most run one day, some several days with different times each day
 * (attendance is taken per day), one has different participants each day (DAY_AUDIENCES) and two have several time slots a day (DAY_SESSIONS). They are created by the demo staff (UserSeeder), so each shows in its creator's
 * colour on the calendar: a program head's are the ones only for the programs they head, every third other one
 * is the administrator's and the rest the activity organizer's.
 *
 *   php artisan db:seed --class=ActivitySeeder
 *
 * Each has a sample poster and venue photos (ActivityPictureSeeder).
 * Seeded activities have a QR code starting with "seed-"; the seeder is skipped when they already exist.
 */
class ActivitySeeder extends Seeder
{
    public const QR_PREFIX = 'seed-';

    /** Pilar College (the default venue) */
    public const VENUE = [6.9091148, 122.0655222];

    /** Places away from the campus (their map pins); every other location is on the campus (VENUE). */
    private const PINS = [
        'Joaquin F. Enriquez Jr. Memorial Sports Complex' => [6.9187400, 122.0760300],
        'Paseo del Mar' => [6.9037600, 122.0726100],
    ];

    /**
     * Completed schedules, oldest first (a title listed again: the same activity held again): title, location (or one per day), programs (null = all), year levels (null = all),
     * and how many days it runs (1 when left out).
     */
    private const COMPLETED = [
        ['General Assembly', 'Pilar College Gymnasium', null, null],
        ['Freshmen Orientation', 'Pilar College Auditorium', null, [1]],
        ['Mass of the Holy Spirit', 'Pilar College Chapel', null, null],
        ['Student Handbook Orientation', 'Pilar College Auditorium', null, [1, 2]],
        ['Linggo ng Wika Program', 'Pilar College Gymnasium', null, null],
        ['Clean-Up Drive', ['Pilar College Grounds', 'Paseo del Mar'], null, null, 2],
        ['IT Week Opening', 'Computer Laboratory', ['BSIT'], null],
        ['Health and Wellness Seminar', 'Audio-Visual Room', ['BSN', 'BSHM'], null],
        ['Career Guidance Talk', 'Audio-Visual Room', null, [3, 4]],
        ['Teachers Day Tribute', 'Pilar College Gymnasium', ['BEED'], null],
        ['Intramurals', ['Pilar College Grounds', 'Joaquin F. Enriquez Jr. Memorial Sports Complex', 'Pilar College Gymnasium'], null, null, 3],
        ['Library Week Program', 'Pilar College Library', ['BLIS'], null],
        ['Tourism Month Showcase', 'Conference Hall', ['BSTM', 'BSHM'], null],
        ['Leadership Training', 'Conference Hall', null, null, 2],
        ['Entrepreneurship Fair', 'Pilar College Grounds', ['BSBA'], null],
        ['Thesis Colloquium', 'Conference Hall', null, [4]],
        ['General Assembly', 'Pilar College Gymnasium', null, null],
        ['Clean-Up Drive', 'Pilar College Grounds', null, null],
        ['Founders Day Celebration', 'Pilar College Gymnasium', null, null, 2],
        ['Mental Health Awareness Talk', 'Audio-Visual Room', null, null],
        ['Nursing Capping Ceremony', 'Pilar College Chapel', ['BSN'], [2]],
        ['Student Council Forum', 'Pilar College Auditorium', null, null],
    ];

    /** Upcoming (pending): title, location (or one per day), days from today, programs (null = all), how many days it runs */
    private const UPCOMING = [
        ['Christmas Program', 'Pilar College Gymnasium', 5, null, 1],
        ['Research Congress', 'Conference Hall', 9, null, 2],
        ['Job Fair', 'Pilar College Grounds', 14, null, 1],
        ['Sports Fest', ['Joaquin F. Enriquez Jr. Memorial Sports Complex', 'Joaquin F. Enriquez Jr. Memorial Sports Complex', 'Paseo del Mar'], 16, null, 3],
        ['IT Hackathon', 'Computer Laboratory', 20, ['BSIT'], 1],
        ['Recognition Day Rehearsal', 'Pilar College Auditorium', 26, null, 1],
    ];

    /** Activities above that are held again (pending): title, location, days from today, how many days it runs */
    private const AGAIN = [
        ['Clean-Up Drive', 'Paseo del Mar', 30, 1],
        ['General Assembly', 'Pilar College Gymnasium', 34, 1],
        ['Leadership Training', 'Conference Hall', 38, 2],
    ];

    /** The titles of the schedules of the activities held several times, in order (the others': their month, "August 2026"). */
    private const SCHEDULE_TITLES = [
        'General Assembly' => ['Opening Assembly', 'Midterm Assembly', 'New Year Assembly'],
        'Clean-Up Drive' => ['Campus and Coast', 'Campus Grounds', 'Paseo del Mar'],
        'Leadership Training' => ['Batch 1', 'Batch 2'],
    ];

    /** No longer used: archived (its attendance records are kept). */
    private const ARCHIVED = 'Student Handbook Orientation';

    /** Activities with their own participants each day: [programs (null = all), year levels (none = all)] per day. */
    private const DAY_AUDIENCES = [
        'Sports Fest' => [[null, [1, 2]], [null, [3, 4]], [null, []]],
    ];

    /**
     * Activities with several time slots a day: for each day, its slots [start hour, end hour, programs (null = all),
     * year levels (none = all)]. (Instead of DAY_TIMES and DAY_AUDIENCES.)
     */
    private const DAY_SESSIONS = [
        'Founders Day Celebration' => [
            [[8, 12, null, [1, 2]], [13, 17, null, [3, 4]]],
            [[8, 12, null, []], [13, 17, ['BEED'], [1]]],
        ],
        'Research Congress' => [
            [[8, 12, ['BSIT'], []], [13, 17, ['BEED'], []]],
            [[8, 12, null, []], [13, 17, ['BEED'], [1]]],
        ],
    ];

    /**
     * The times of each day of an activity of several days (start hour, end hour), in turn: a morning, an
     * afternoon, then a shorter morning.
     */
    private const DAY_TIMES = [[8, 12], [13, 17], [9, 11]];

    public function run(): void
    {
        if (ActivityDay::where('qr_code', 'like', self::QR_PREFIX.'%')->exists()) {
            $this->command?->warn('ActivitySeeder: the test activities already exist, skipped.');

            return;
        }

        $semester = Semester::current();
        $organizer = User::where('email', 'organizer@campustrack.test')->first() ?? User::withRole('Administrator')->first();
        $admin = User::where('email', 'admin@campustrack.test')->first() ?? $organizer;
        $heads = User::withRole('Program Head')->with('headedPrograms')->orderBy('id')->get();
        $programs = Program::pluck('id', 'abbreviation');

        // who creates each activity (by its programs and its place in the list)
        $others = 0;
        $creator = function (?array $programCodes) use ($organizer, $admin, $heads, &$others): User {
            $head = $programCodes ? $heads->first(fn (User $head) => array_diff($programCodes, $head->headedPrograms->pluck('abbreviation')->all()) === []) : null;
            if ($head) {
                return $head;
            }

            return $others++ % 3 === 2 ? $admin : $organizer;
        };

        if (! $semester || ! $organizer) {
            $this->command?->error('ActivitySeeder needs a organizer account and a current semester (run DatabaseSeeder first).');

            return;
        }

        // completed: one every few days from the start of the semester to yesterday
        $start = CarbonImmutable::parse($semester->start_date)->startOfDay();
        $step = max(1, intdiv($start->diffInDays(CarbonImmutable::yesterday()), count(self::COMPLETED)));

        foreach (self::COMPLETED as $index => $row) {
            [$title, $location, $programCodes, $yearLevels] = $row;
            $dayCount = $row[4] ?? 1;
            // a multi-day activity must have ended by yesterday
            $first = $start->addDays(min(($index + 1) * $step - 1, max(0, $start->diffInDays(CarbonImmutable::yesterday()) - $dayCount + 1)));
            $days = $this->days($first, $dayCount, 8 + ($index % 4) * 2, 2 + $index % 2);
            // (held again: another schedule of its organizer's activity)
            $series = Activity::where('title', $title)->first();
            $this->create($series?->organizer ?? $creator($programCodes), $programs, $title, $location, $days, 'completed', $programCodes, $yearLevels, $series);
        }

        foreach (self::UPCOMING as [$title, $location, $inDays, $programCodes, $dayCount]) {
            $days = $this->days(CarbonImmutable::today()->addDays($inDays), $dayCount, 9, 3);
            $this->create($creator($programCodes), $programs, $title, $location, $days, 'pending', $programCodes, null);
        }

        foreach (self::AGAIN as [$title, $location, $inDays, $dayCount]) {
            $series = Activity::where('title', $title)->firstOrFail();
            $days = $this->days(CarbonImmutable::today()->addDays($inDays), $dayCount, 9, 3);
            $this->create($series->organizer, $programs, $title, $location, $days, 'pending', null, null, $series);
        }

        Activity::where('title', self::ARCHIVED)->firstOrFail()->update(['archived_at' => now()]);

        // their posters and venue photos
        $this->call(ActivityPictureSeeder::class);

        $this->command?->info(sprintf(
            'ActivitySeeder: created %d activities with %d schedules (%d completed, %d upcoming).',
            Activity::count(),
            ActivitySchedule::count(),
            count(self::COMPLETED),
            count(self::UPCOMING) + count(self::AGAIN)
        ));
    }

    /**
     * The days of an activity from $first: one day from $hour for $hours hours, or several consecutive days, each
     * with its own times (DAY_TIMES).
     *
     * @return array<int, array{date: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable}>
     */
    private function days(CarbonImmutable $first, int $count, int $hour, int $hours): array
    {
        if ($count <= 1) {
            $begins = $first->setTime($hour, 0);

            return [['date' => $first->format('Y-m-d'), 'starts_at' => $begins, 'ends_at' => $begins->addHours($hours)]];
        }

        return collect(range(0, $count - 1))->map(function (int $offset) use ($first) {
            $date = $first->addDays($offset);
            [$from, $to] = self::DAY_TIMES[$offset % count(self::DAY_TIMES)];

            return ['date' => $date->format('Y-m-d'), 'starts_at' => $date->setTime($from, 0), 'ends_at' => $date->setTime($to, 0)];
        })->all();
    }

    /** @param  string|array<int, string>  $location  one place, or one per day */
    private function create(User $organizer, $programs, string $title, string|array $location, array $days, string $status, ?array $programCodes, ?array $yearLevels, ?Activity $series = null): void
    {
        // made two weeks before its first day (today for one further ahead): its reference number is of that date
        $createdAt = $days[0]['starts_at']->subWeeks(2)->setTime(9, 0)->min(now());
        // the activity (its title and organizer) the first time it is held, then this schedule of it
        if (! $series) {
            $series = new Activity(['title' => $title, 'organizer_id' => $organizer->id]);
            $series->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();
        }
        $activity = new ActivitySchedule([
            'activity_id' => $series->id,
            'schedule_title' => self::SCHEDULE_TITLES[$title][$series->schedules()->count()] ?? $days[0]['starts_at']->format('F Y'),
            'description' => count($days) > 1
                ? "$title for the students of Pilar College, over ".count($days).' days.'
                : "$title for the students of Pilar College.",
            'program_scope' => $programCodes ? 'specific' : 'all',
            'year_levels' => $yearLevels,
        ]);
        $activity->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();
        $activity->syncPrograms($programCodes ? collect($programCodes)->map(fn ($code) => $programs[$code])->values()->all() : []);

        // its schedule: one row per day, each with its place (its map pin: check-in verifies the location)
        $days = isset(self::DAY_SESSIONS[$title]) ? $this->sessions($title, $days) : array_map(fn (array $day, int $index) => [...$day, 'index' => $index], $days, array_keys($days));
        $activity->syncSchedule(array_map(function (array $day) use ($title, $programs, $location, $status) {
            $index = $day['index'];
            $place = is_array($location) ? $location[$index] : $location;
            [$latitude, $longitude] = self::PINS[$place] ?? self::VENUE;

            return [
                'date' => $day['date'],
                'session' => $day['session'] ?? 1,
                'starts_at' => $day['starts_at']->format('Y-m-d H:i:s'),
                'ends_at' => $day['ends_at']->format('Y-m-d H:i:s'),
                // registration opens 30 minutes before the first time of a date, 15 before its later ones
                'registration_minutes' => ($day['session'] ?? 1) > 1 ? 15 : 30,
                // each day has its own QR code
                'qr_code' => self::QR_PREFIX.Str::random(27),
                // each day has its own status
                'status' => $status,
                'location' => $place,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'geofence_radius' => 120,
                ...$this->dayAudience($day['audience'] ?? self::DAY_AUDIENCES[$title][$index] ?? null, $programs),
            ];
        }, $days));
    }

    /** The time slots of these days (DAY_SESSIONS), each with its times and participants. */
    private function sessions(string $title, array $days): array
    {
        return collect($days)->flatMap(fn (array $day, int $index) => collect(self::DAY_SESSIONS[$title][$index])->map(fn (array $slot, int $number) => [
            'date' => $day['date'],
            'session' => $number + 1,
            'starts_at' => $day['starts_at']->setTime($slot[0], 0),
            'ends_at' => $day['starts_at']->setTime($slot[1], 0),
            'audience' => [$slot[2], $slot[3]],
            'index' => $index,
        ]))->all();
    }

    /** A day's own participants ([programs, year levels]), or nothing: the activity's. */
    private function dayAudience(?array $audience, $programs): array
    {
        if ($audience === null) {
            return [];
        }
        [$codes, $yearLevels] = $audience;

        return [
            'program_scope' => $codes ? 'specific' : 'all',
            'program_ids' => collect($codes)->map(fn (string $code) => $programs[$code])->all(),
            'year_levels' => $yearLevels,
        ];
    }
}
