<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\IpBlocklist;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sign-in and security events of the last 24 hours, for System > Security Monitor:
 * - an outside address guessing accounts (many emails, some with no account), locked out, then blocked by the
 *   administrator, and its requests refused after that (it is on the blocked IP list for 7 days)
 * - another outside address trying one student's password until the account is locked there, in the last hour
 *   (the threat level shows it)
 * - students mistyping their password on campus, then signing in
 * - sign-ins refused (a deactivated account, an account on another device), and an administrator's unlock
 *
 *   php artisan db:seed --class=SecurityMonitorSeeder
 *
 * The outside addresses are from the ranges reserved for documentation (203.0.113.0/24, 198.51.100.0/24): no real
 * device is blocked. Skipped when its events are already there (the blocked address's).
 */
class SecurityMonitorSeeder extends Seeder
{
    /** Guesses accounts (many emails): ends up blocked. */
    public const ATTACKER_IP = '203.0.113.45';

    /** Tries one student's password: that account is locked there. */
    public const BRUTE_FORCE_IP = '198.51.100.23';

    private const SEED = 11;

    private const AGENTS = [
        'bot' => 'python-requests/2.31.0',
        'script' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/120.0 Safari/537.36',
        'windows' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36',
        'android' => 'Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Mobile Safari/537.36',
        'iphone' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
    ];

    /** Emails no account has (guessed). */
    private const GUESSED = ['admin@campustrack.edu', 'registrar@campustrack.test', 'test@campustrack.test', 'root@campustrack.test', 'dean@campustrack.test'];

    public function run(): void
    {
        if (ActivityLog::query()->where('ip_address', self::ATTACKER_IP)->exists()) {
            $this->command?->info('The seeded security events are already there.');

            return;
        }

        $admin = User::query()->withRole('Administrator')->orderBy('id')->first();
        $students = User::query()->withRole('Participant')->orderBy('id')->limit(40)->get();
        if (! $admin || $students->count() < 6) {
            $this->command?->warn('Not enough accounts for the security events: run the UserSeeder and StudentSeeder first.');

            return;
        }

        mt_srand(self::SEED);
        $now = Carbon::now();
        $rows = [];
        $add = function (?User $user, string $category, string $action, string $description, Carbon $at, string $ip, string $agent, array $properties = []) use (&$rows) {
            $rows[] = [
                'user_id' => $user?->id,
                'category' => $category,
                'action' => $action,
                'description' => $description,
                'subject_type' => null,
                'subject_id' => null,
                'properties' => $properties ? json_encode($properties) : null,
                'ip_address' => $ip,
                'user_agent' => self::AGENTS[$agent],
                'created_at' => $at,
            ];
        };
        $failed = fn (string $email, ?User $user, Carbon $at, string $ip, string $agent) => $add($user, 'auth', 'login.failed', "Failed sign-in for {$email}", $at, $ip, $agent, ['email' => $email]);
        $locked = fn (string $email, ?User $user, Carbon $at, string $ip, string $agent) => $add($user, 'auth', 'login.locked', "Sign-in locked for {$email} after 5 failed attempts", $at, $ip, $agent, ['email' => $email]);

        // 1. an outside address guessing accounts, about 5 hours ago: real students' emails and made-up ones
        $at = $now->copy()->subHours(5)->subMinutes(12);
        $targets = [...$students->take(6)->map(fn (User $student) => [$student->email, $student])->all(), ...array_map(fn (string $email) => [$email, null], self::GUESSED)];
        foreach ($targets as $index => [$email, $user]) {
            $at = $at->copy()->addSeconds(mt_rand(4, 25));
            $failed($email, $user, $at, self::ATTACKER_IP, 'bot');
            // one student's email is tried again and again: locked there
            if ($index === 0) {
                foreach (range(1, 4) as $retry) {
                    $at = $at->copy()->addSeconds(mt_rand(2, 8));
                    $failed($email, $user, $at, self::ATTACKER_IP, 'bot');
                }
                $locked($email, $user, $at, self::ATTACKER_IP, 'bot');
            }
        }

        // the administrator blocks it, and its later requests are refused
        $blockedAt = $at->copy()->addMinutes(9);
        $add($admin, 'security', 'admin.security.block', 'Blocked an IP address '.self::ATTACKER_IP, $blockedAt, '192.168.1.10', 'windows', ['ip' => self::ATTACKER_IP, 'result' => 'The IP address '.self::ATTACKER_IP.' is blocked for 7 days.']);
        foreach (['/login', '/admin/login', '/login'] as $index => $path) {
            $add(null, 'security', 'security.blocked-request', 'Refused a request from the blocked IP address '.self::ATTACKER_IP, $blockedAt->copy()->addMinutes(12 + $index * 41), self::ATTACKER_IP, 'bot', ['path' => $path]);
        }
        IpBlocklist::block(self::ATTACKER_IP, 7 * 24 * 60, $admin, $blockedAt);

        // 2. another outside address trying one student's password, in the last hour: locked there
        $victim = $students[7] ?? $students->last();
        $at = $now->copy()->subMinutes(38);
        foreach (range(1, 5) as $attempt) {
            $at = $at->copy()->addSeconds(mt_rand(20, 70));
            $failed($victim->email, $victim, $at, self::BRUTE_FORCE_IP, 'script');
        }
        $locked($victim->email, $victim, $at, self::BRUTE_FORCE_IP, 'script');

        // 3. students mistyping their password on campus, then signing in
        foreach ($students->slice(10, 5) as $student) {
            $at = $now->copy()->subHours(mt_rand(1, 20))->subMinutes(mt_rand(0, 59));
            $ip = '192.168.'.mt_rand(0, 3).'.'.mt_rand(2, 254);
            $agent = mt_rand(0, 1) ? 'android' : 'iphone';
            foreach (range(1, mt_rand(1, 2)) as $typo) {
                $at = $at->copy()->addSeconds(mt_rand(8, 30));
                $failed($student->email, $student, $at, $ip, $agent);
            }
            $add($student, 'auth', 'login', 'Signed in', $at->copy()->addSeconds(mt_rand(10, 40)), $ip, $agent);
        }

        // one of them locked themselves out this morning; the administrator unlocked them
        $forgetful = $students[16] ?? $students->last();
        $at = $now->copy()->subHours(9);
        $ip = '192.168.2.77';
        foreach (range(1, 5) as $attempt) {
            $at = $at->copy()->addSeconds(mt_rand(10, 40));
            $failed($forgetful->email, $forgetful, $at, $ip, 'android');
        }
        $locked($forgetful->email, $forgetful, $at, $ip, 'android');
        $add($admin, 'security', 'admin.security.unlock', "Unlocked sign-in for {$forgetful->email} from {$ip}", $at->copy()->addMinutes(3), '192.168.1.10', 'windows', ['email' => $forgetful->email, 'ip' => $ip]);
        $add($forgetful, 'auth', 'login', 'Signed in', $at->copy()->addMinutes(5), $ip, 'android');

        // 4. sign-ins refused
        $add($students[20] ?? $students->last(), 'auth', 'login.refused', 'Sign-in refused: the account is deactivated', $now->copy()->subHours(3)->subMinutes(20), '192.168.0.58', 'iphone');
        $add($students[21] ?? $students->first(), 'auth', 'login.blocked', 'Sign-in refused: the account is signed in on another device', $now->copy()->subHours(2)->subMinutes(5), '192.168.3.140', 'android');

        // the administrator's own sign-in this morning
        $add($admin, 'auth', 'login', 'Signed in', $now->copy()->subHours(10), '192.168.1.10', 'windows');

        usort($rows, fn ($a, $b) => $a['created_at'] <=> $b['created_at']);
        ActivityLog::query()->insert($rows);

        $this->command?->info('Seeded '.count($rows).' security events, and blocked '.self::ATTACKER_IP.' for 7 days.');
    }
}
