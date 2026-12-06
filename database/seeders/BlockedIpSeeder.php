<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\BlockedIp;
use App\Models\User;
use App\Support\IpBlocklist;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Blocked IP addresses (blocked_ips; System > Security Monitor > Blocked IPs), one for each block length, each blocked
 * by the administrator with its "IP blocked" log entry, and the requests refused from it since:
 * - 198.51.100.77: guessed passwords across many accounts 3 days ago: blocked until unblocked
 * - 203.0.113.200: scanned the sign-in pages 6 hours ago: blocked for 24 hours
 * - 198.51.100.140: hammered sign-in 20 minutes ago: blocked for 1 hour
 * (203.0.113.45, blocked for 7 days, is the SecurityMonitorSeeder's.)
 *
 *   php artisan db:seed --class=BlockedIpSeeder
 *
 * The addresses are from the ranges reserved for documentation: no real device is blocked. A block already there is
 * left as it is.
 */
class BlockedIpSeeder extends Seeder
{
    /** [IP, blocked (minutes ago), minutes blocked (null: until unblocked), refused requests since, failed sign-ins before] */
    public const BLOCKS = [
        ['198.51.100.77', 3 * 24 * 60, null, 6, 24],
        ['203.0.113.200', 6 * 60, 24 * 60, 3, 0],
        ['198.51.100.140', 20, 60, 2, 12],
    ];

    private const ADMIN_IP = '192.168.1.10';

    private const ADMIN_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36';

    private const BOT_AGENT = 'python-requests/2.31.0';

    public function run(): void
    {
        $admin = User::query()->withRole('Administrator')->orderBy('id')->first();
        if (! $admin) {
            $this->command?->warn('No administrator to block the addresses: run the UserSeeder first.');

            return;
        }

        $emails = User::query()->withRole('Participant')->orderBy('id')->limit(30)->pluck('email')->all();
        $now = Carbon::now();
        $rows = [];
        $seeded = 0;

        foreach (self::BLOCKS as [$ip, $minutesAgo, $length, $refused, $failures]) {
            if (BlockedIp::query()->where('ip_address', $ip)->exists()) {
                continue;
            }

            $blockedAt = $now->copy()->subMinutes($minutesAgo);
            $log = fn (?User $user, string $category, string $action, string $description, Carbon $at, string $from, string $agent, array $properties = []) => [
                'user_id' => $user?->id,
                'category' => $category,
                'action' => $action,
                'description' => $description,
                'subject_type' => null,
                'subject_id' => null,
                'properties' => $properties ? json_encode($properties) : null,
                'ip_address' => $from,
                'user_agent' => $agent,
                'created_at' => $at,
            ];

            // what it did before it was blocked: failed sign-ins with students' emails
            for ($i = 0; $i < $failures; $i++) {
                $email = $emails ? $emails[$i % count($emails)] : "user{$i}@campustrack.test";
                $at = $blockedAt->copy()->subSeconds(($failures - $i) * 9 + 60);
                $rows[] = $log(null, 'auth', 'login.failed', "Failed sign-in for {$email}", $at, $ip, self::BOT_AGENT, ['email' => $email]);
            }

            // the administrator blocks it
            $until = $length ? 'for '.IpBlocklist::DURATIONS[(string) $length] : 'until it is unblocked';
            $rows[] = $log($admin, 'security', 'admin.security.block', "Blocked an IP address {$ip}", $blockedAt, self::ADMIN_IP, self::ADMIN_AGENT, [
                'ip' => $ip,
                'result' => "The IP address {$ip} is blocked {$until}.",
            ]);
            IpBlocklist::block($ip, $length, $admin, $blockedAt);

            // and its requests are refused since (one logged every 10 minutes at most)
            for ($i = 1; $i <= $refused; $i++) {
                $at = $blockedAt->copy()->addMinutes((int) round($minutesAgo / ($refused + 1) * $i));
                if ($at->isFuture()) {
                    break;
                }
                $rows[] = $log(null, 'security', 'security.blocked-request', "Refused a request from the blocked IP address {$ip}", $at, $ip, self::BOT_AGENT, ['path' => $i % 2 ? '/login' : '/']);
            }

            $seeded++;
        }

        usort($rows, fn ($a, $b) => $a['created_at'] <=> $b['created_at']);
        if ($rows) {
            ActivityLog::query()->insert($rows);
        }

        $this->command?->info("Blocked {$seeded} IP address(es) (and logged what they did).");
    }
}
