<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\ActivityLog;
use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * The users' activity log (App\Support\ActivityLog), for the Activity Logs page and report:
 * - 100 entries spread over the last 60 days: sign-ins and sign-outs, failed and refused sign-ins, lockouts, and the
 *   changes each role makes (administrators: accounts, programs, settings; activity organizers and program heads:
 *   activities; students: attendance and their profile)
 * - and every student's own: a few sign-ins (each followed by a sign-out), and their latest check-ins (from their
 *   attendance records, at the time they checked in)
 *
 *   php artisan db:seed --class=ActivityLogSeeder
 *
 * Same entries on every run (fixed seed); skipped when the activity log already has entries.
 */
class ActivityLogSeeder extends Seeder
{
    public const COUNT = 100;

    private const SEED = 7;

    private const DAYS = 60;

    /** Each student's own: sign-ins (between these), and at most this many of their check-ins. */
    private const STUDENT_SIGN_INS = [1, 3];

    private const STUDENT_CHECK_INS = 3;

    /** What each role does: [weight, category, action, description (":subject" is filled in)]. */
    private const ROLE_ACTIONS = [
        'Administrator' => [
            [6, 'auth', 'login', 'Signed in'],
            [2, 'auth', 'logout', 'Signed out'],
            [3, 'users', 'admin.users.store', 'Created account :student'],
            [3, 'users', 'admin.users.update', 'Updated account :student'],
            [1, 'users', 'admin.users.active', 'Deactivated the account of :student'],
            [1, 'users', 'admin.users.assign-role', 'Changed the role of :student'],
            [1, 'users', 'admin.users.reset-password', 'Reset the password of :student'],
            [1, 'profile', 'admin.account.password', 'Changed their password'],
            [1, 'programs', 'admin.programs.update', 'Updated program :program'],
            [1, 'settings', 'admin.backups.store', 'Made a backup'],
            [1, 'settings', 'admin.settings.clear-cache', 'Cleared the cache'],
            [1, 'imports', 'admin.users.import', 'Uploaded a user import file'],
        ],
        'Activity Organizer' => [
            [5, 'auth', 'login', 'Signed in'],
            [2, 'auth', 'logout', 'Signed out'],
            [2, 'activities', 'admin.activities.store', 'Created activity :activity'],
            [3, 'activities', 'admin.activities.update', 'Updated activity :activity'],
            [1, 'activities', 'admin.activities.activate', 'Activated activity :activity'],
            [1, 'activities', 'admin.activities.complete', 'Completed activity :activity'],
            [1, 'activities', 'admin.activities.kiosks.store', 'Added a kiosk to activity :activity'],
            [2, 'attendance', 'admin.attendance-requests.approve', 'Approved the attendance request of :student (Time In) at :activity'],
            [1, 'attendance', 'admin.attendance-requests.reject', 'Rejected the attendance request of :student (Time In) at :activity'],
        ],
        'Program Head' => [
            [5, 'auth', 'login', 'Signed in'],
            [2, 'auth', 'logout', 'Signed out'],
            [1, 'activities', 'admin.activities.store', 'Created activity :activity'],
            [2, 'activities', 'admin.activities.update', 'Updated activity :activity'],
            [1, 'profile', 'profile.photo.update', 'Changed their profile picture'],
        ],
        'Participant' => [
            [6, 'auth', 'login', 'Signed in'],
            [2, 'auth', 'logout', 'Signed out'],
            [3, 'auth', 'login.failed', 'Failed sign-in for :email'],
            [1, 'auth', 'login.refused', 'Sign-in refused: the account is deactivated'],
            [1, 'auth', 'login.blocked', 'Sign-in refused: the account is signed in on another device'],
            [1, 'auth', 'login.locked', 'Sign-in locked for :email after 5 failed attempts'],
            [3, 'attendance', 'activities.attendance.scan', 'Recorded attendance at :activity'],
            [1, 'profile', 'profile.photo.update', 'Changed their profile picture'],
        ],
    ];

    /** How often each role appears. */
    private const ROLE_WEIGHTS = ['Administrator' => 3, 'Activity Organizer' => 3, 'Program Head' => 2, 'Participant' => 5];

    private const AGENTS = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36',
        'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
        'Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Mobile Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15',
    ];

    public function run(): void
    {
        if (ActivityLog::query()->exists()) {
            $this->command?->info('The activity log already has entries: nothing seeded.');

            return;
        }

        $users = collect(self::ROLE_WEIGHTS)->keys()
            ->mapWithKeys(fn (string $role) => [$role => User::query()->withRole($role)->orderBy('id')->limit(30)->get()])
            ->filter(fn ($accounts) => $accounts->isNotEmpty());
        if ($users->isEmpty()) {
            $this->command?->warn('No accounts to log activity for: run the UserSeeder first.');

            return;
        }

        $activities = Activity::query()->orderBy('id')->pluck('title')->all();
        $programs = Program::query()->orderBy('abbreviation')->pluck('abbreviation')->all();
        $students = User::query()->withRole('Participant')->with('profile')->orderBy('id')->limit(50)->get();

        mt_srand(self::SEED);
        $now = Carbon::now();
        $rows = [];

        for ($i = 0; $i < self::COUNT; $i++) {
            $role = $this->pick(array_map(fn ($weight, $role) => [$weight, $role], self::ROLE_WEIGHTS, array_keys(self::ROLE_WEIGHTS)), fn ($row) => $users->has($row[1]))[1];
            $user = $users[$role][mt_rand(0, $users[$role]->count() - 1)];
            [, $category, $action, $description] = $this->pick(self::ROLE_ACTIONS[$role]);

            $student = $students->isNotEmpty() ? $students[mt_rand(0, $students->count() - 1)] : null;
            $description = strtr($description, [
                ':student' => $student?->name ?? 'a student',
                ':activity' => $activities ? $activities[mt_rand(0, count($activities) - 1)] : 'an activity',
                ':program' => $programs ? $programs[mt_rand(0, count($programs) - 1)] : 'a program',
                ':email' => $user->email,
            ]);

            // spread over the last days, in working hours
            $at = $now->copy()->subDays(mt_rand(0, self::DAYS))->setTime(mt_rand(7, 19), mt_rand(0, 59), mt_rand(0, 59));
            if ($at->isFuture()) {
                $at = $now->copy()->subMinutes(mt_rand(1, 240));
            }

            $rows[] = [
                'user_id' => $user->id,
                'category' => $category,
                'action' => $action,
                'description' => $description,
                'subject_type' => null,
                'subject_id' => null,
                'properties' => null,
                'ip_address' => '192.168.'.mt_rand(0, 3).'.'.mt_rand(2, 254),
                'user_agent' => self::AGENTS[mt_rand(0, count(self::AGENTS) - 1)],
                'created_at' => $at,
            ];
        }

        $general = count($rows);
        $rows = [...$rows, ...$this->studentRows($now)];

        usort($rows, fn ($a, $b) => $a['created_at'] <=> $b['created_at']);
        foreach (array_chunk($rows, 500) as $chunk) {
            ActivityLog::query()->insert($chunk);
        }

        $this->command?->info("Seeded {$general} activity log entries, and ".(count($rows) - $general).' of the students\' own.');
    }

    /** Every student's own entries: sign-ins and sign-outs, and their latest check-ins. */
    private function studentRows(Carbon $now): array
    {
        $rows = [];

        User::query()->withRole('Participant')->orderBy('id')
            ->with(['attendances' => fn ($query) => $query->with('activity')->latest('check_in_time')])
            ->chunk(200, function ($students) use (&$rows, $now) {
                foreach ($students as $student) {
                    $agent = self::AGENTS[mt_rand(0, count(self::AGENTS) - 1)];
                    $ip = '192.168.'.mt_rand(0, 3).'.'.mt_rand(2, 254);
                    $row = fn (string $action, string $description, Carbon $at, ?string $subjectType = null, ?int $subjectId = null) => [
                        'user_id' => $student->id,
                        'category' => str_starts_with($action, 'activities.') ? 'attendance' : 'auth',
                        'action' => $action,
                        'description' => $description,
                        'subject_type' => $subjectType,
                        'subject_id' => $subjectId,
                        'properties' => null,
                        'ip_address' => $ip,
                        'user_agent' => $agent,
                        'created_at' => $at,
                    ];

                    // signed in (and out, a while later)
                    for ($i = mt_rand(...self::STUDENT_SIGN_INS); $i > 0; $i--) {
                        $at = $now->copy()->subDays(mt_rand(0, self::DAYS))->setTime(mt_rand(7, 18), mt_rand(0, 59), mt_rand(0, 59));
                        if ($at->isFuture()) {
                            $at = $now->copy()->subMinutes(mt_rand(30, 300));
                        }
                        $rows[] = $row('login', 'Signed in', $at);
                        $out = $at->copy()->addMinutes(mt_rand(5, 90));
                        if ($out->isPast()) {
                            $rows[] = $row('logout', 'Signed out', $out);
                        }
                    }

                    // their latest check-ins, when they happened
                    foreach ($student->attendances->filter(fn ($attendance) => $attendance->activity && $attendance->check_in_time)->take(self::STUDENT_CHECK_INS) as $attendance) {
                        $rows[] = $row(
                            'activities.attendance.scan',
                            'Recorded attendance at '.$attendance->activity->title,
                            Carbon::parse($attendance->check_in_time),
                            'ActivitySchedule',
                            $attendance->activity_schedule_id,
                        );
                    }
                }
            });

        return $rows;
    }

    /** A weighted pick: rows of [weight, ...]. */
    private function pick(array $rows, ?callable $allowed = null): array
    {
        $rows = array_values($allowed ? array_filter($rows, $allowed) : $rows);
        $roll = mt_rand(1, array_sum(array_column($rows, 0)));
        foreach ($rows as $row) {
            if (($roll -= $row[0]) <= 0) {
                return $row;
            }
        }

        return end($rows);
    }
}
