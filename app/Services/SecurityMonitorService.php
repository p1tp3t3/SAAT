<?php

namespace App\Services;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\ActivityLog as LogEntry;
use App\Models\User;
use App\Support\ActivityLog;
use App\Support\IpBlocklist;
use App\Support\Present;
use App\Support\UserSessions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The Security Monitor (System > Security Monitor): what is happening to sign-in right now, from the activity log
 * and the sign-in locks (LoginRequest): a threat level, the last hour and day, the IP addresses and accounts being
 * tried (locked or not), and the latest security events.
 */
class SecurityMonitorService
{
    /** The security logs: the activity log's sign-in and security entries (sign-ins, failures, locks, blocks...). */
    public const LOG_CATEGORIES = ['auth', 'security'];

    /** How many rows the lists hold. */
    private const TOP = 10;

    private const FEED = 300;

    public function snapshot(): array
    {
        $now = now();
        $day = $now->copy()->subDay();
        $hour = $now->copy()->subHour();
        $since = fn (Carbon $from) => LogEntry::query()->where('created_at', '>=', $from);

        $failedHour = $since($hour)->where('action', 'login.failed')->count();
        $failedDay = $since($day)->where('action', 'login.failed')->count();
        $lockedDay = $since($day)->where('action', 'login.locked')->count();
        $ips = $this->ips($day);
        $accounts = $this->accounts($day);

        return [
            'level' => $this->level($failedHour, $ips, $accounts, $lockedDay),
            'totals' => [
                'failed_hour' => $failedHour,
                'failed_day' => $failedDay,
                'locked_day' => $lockedDay,
                'refused_day' => $since($day)->whereIn('action', ['login.refused', 'login.blocked'])->count(),
                'sign_ins_day' => $since($day)->where('action', 'login')->count(),
                'active_sessions' => UserSessions::active()->count(),
                'locked_now' => $ips->where('locked', true)->count() + $accounts->sum(fn (array $account) => count($account['locked_ips'])),
            ],
            'ips' => $ips->values(),
            'accounts' => $accounts->values(),
            'events' => $this->events(),
            'blockedIps' => IpBlocklist::forDisplay(),
            'durations' => collect(IpBlocklist::DURATIONS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
            // the administrator's own address: it cannot be blocked
            'yourIp' => request()->ip(),
            'checkedAt' => $now->format('g:i:s A'),
            'limits' => [
                'account' => ['attempts' => LoginRequest::MAX_ATTEMPTS, 'minutes' => intdiv(LoginRequest::LOCK_SECONDS, 60)],
                'ip' => ['attempts' => LoginRequest::MAX_IP_ATTEMPTS, 'minutes' => intdiv(LoginRequest::IP_LOCK_SECONDS, 60)],
            ],
        ];
    }

    /**
     * What the administrator's dashboard shows of it: the threat level, and the IP addresses with the most failed
     * sign-ins in the day (blocked, locked or watched), with what blocking one needs.
     */
    public function summary(int $top = 5): array
    {
        $day = now()->subDay();
        $ips = $this->ips($day);

        return [
            'level' => $this->level(
                LogEntry::query()->where('created_at', '>=', now()->subHour())->where('action', 'login.failed')->count(),
                $ips,
                $this->accounts($day),
                LogEntry::query()->where('created_at', '>=', $day)->where('action', 'login.locked')->count(),
            ),
            'ips' => $ips->take($top)->values(),
            'durations' => collect(IpBlocklist::DURATIONS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
            'yourIp' => request()->ip(),
        ];
    }

    /** Clears a sign-in lock: an email from an IP, or an IP (any email). Returns whether one was there. */
    public function unlock(string $type, string $ip, ?string $email = null): bool
    {
        $key = $type === 'ip' ? LoginRequest::ipKey($ip) : LoginRequest::accountKey((string) $email, $ip);
        $max = $type === 'ip' ? LoginRequest::MAX_IP_ATTEMPTS : LoginRequest::MAX_ATTEMPTS;
        $locked = RateLimiter::tooManyAttempts($key, $max);
        RateLimiter::clear($key);

        return $locked;
    }

    /**
     * Normal, elevated or high, with the reasons: high when an IP is locked, several accounts are locked or there is
     * a burst of failures; elevated with some failures or a lock in the day.
     */
    private function level(int $failedHour, Collection $ips, Collection $accounts, int $lockedDay): array
    {
        $lockedIps = $ips->where('locked', true)->count();
        $lockedAccounts = $accounts->filter(fn (array $account) => $account['locked_ips'] !== [])->count();
        $reasons = array_values(array_filter([
            $lockedIps ? "{$lockedIps} IP ".Str::plural('address', $lockedIps).' locked for guessing accounts' : null,
            ($blocked = count(IpBlocklist::all())) ? "{$blocked} IP ".Str::plural('address', $blocked).' blocked' : null,
            $lockedAccounts ? "{$lockedAccounts} ".Str::plural('account', $lockedAccounts).' locked after wrong passwords' : null,
            $failedHour ? "{$failedHour} failed ".Str::plural('sign-in', $failedHour).' in the last hour' : null,
            ! $lockedAccounts && $lockedDay ? "{$lockedDay} ".Str::plural('lock', $lockedDay).' in the last 24 hours' : null,
        ]));

        $key = match (true) {
            $lockedIps > 0 || $lockedAccounts >= 3 || $failedHour >= 30 => 'high',
            $lockedAccounts > 0 || $failedHour >= 5 || $lockedDay > 0 => 'elevated',
            default => 'normal',
        };

        return [
            'key' => $key,
            'label' => ['normal' => 'Normal', 'elevated' => 'Elevated', 'high' => 'High'][$key],
            'reasons' => $reasons ?: ['No unusual sign-in activity in the last 24 hours.'],
        ];
    }

    /** The IP addresses with failed sign-ins in the day, most first: how many, how many accounts, locked now. */
    private function ips(Carbon $from): Collection
    {
        $rows = LogEntry::query()
            ->where('action', 'login.failed')
            ->where('created_at', '>=', $from)
            ->whereNotNull('ip_address')
            ->get(['ip_address', 'description', 'properties', 'created_at'])
            ->groupBy('ip_address');

        return $rows
            ->map(function (Collection $entries, string $ip) {
                $key = LoginRequest::ipKey($ip);
                $locked = RateLimiter::tooManyAttempts($key, LoginRequest::MAX_IP_ATTEMPTS);
                $blocked = IpBlocklist::isBlocked($ip);

                return [
                    'ip' => $ip,
                    'failures' => $entries->count(),
                    'accounts' => $entries->map(fn (LogEntry $entry) => $this->emailOf($entry))->filter()->unique()->count(),
                    'last_seen' => Present::date($entries->max('created_at'), 'M d, g:i A'),
                    'last_at' => $entries->max('created_at')?->timestamp,
                    'locked' => $locked,
                    'blocked' => $blocked,
                    'unlocks_in' => $locked ? $this->minutes(RateLimiter::availableIn($key)) : null,
                ];
            })
            ->sortByDesc(fn (array $row) => [$row['locked'], $row['failures'], $row['last_at']])
            ->take(self::TOP);
    }

    /** The emails tried in the day, most first: the account (if there is one), from how many IPs, and the IPs it is locked from. */
    private function accounts(Carbon $from): Collection
    {
        $entries = LogEntry::query()
            ->where('action', 'login.failed')
            ->where('created_at', '>=', $from)
            ->get(['user_id', 'ip_address', 'description', 'properties', 'created_at'])
            ->groupBy(fn (LogEntry $entry) => $this->emailOf($entry) ?? '');
        $entries->forget('');
        $users = User::query()->with('roles')->whereIn('email', $entries->keys())->get()->keyBy(fn (User $user) => Str::lower($user->email));

        return $entries
            ->map(function (Collection $rows, string $email) use ($users) {
                $ips = $rows->pluck('ip_address')->filter()->unique()->values();
                $lockedIps = $ips
                    ->filter(fn (string $ip) => RateLimiter::tooManyAttempts(LoginRequest::accountKey($email, $ip), LoginRequest::MAX_ATTEMPTS))
                    ->map(fn (string $ip) => ['ip' => $ip, 'unlocks_in' => $this->minutes(RateLimiter::availableIn(LoginRequest::accountKey($email, $ip)))])
                    ->values()
                    ->all();
                $user = $users->get($email);

                return [
                    'email' => $email,
                    'name' => $user?->name,
                    'role' => $user?->roles->first()?->display_name,
                    'exists' => (bool) $user,
                    'failures' => $rows->count(),
                    'ips' => $ips->count(),
                    'last_seen' => Present::date($rows->max('created_at'), 'M d, g:i A'),
                    'last_at' => $rows->max('created_at')?->timestamp,
                    'locked_ips' => $lockedIps,
                ];
            })
            ->sortByDesc(fn (array $row) => [count($row['locked_ips']) > 0, $row['failures'], $row['last_at']])
            ->take(self::TOP);
    }

    /** The latest security logs: sign-ins and sign-outs, failed, locked and refused sign-ins, unlocks and blocks. */
    private function events(): Collection
    {
        return LogEntry::query()
            ->with('user.roles')
            ->whereIn('category', self::LOG_CATEGORIES)
            ->latest('created_at')
            ->latest('id')
            ->limit(self::FEED)
            ->get()
            ->map(fn (LogEntry $entry) => [
                'id' => $entry->id,
                'action' => $entry->action,
                'description' => $entry->description,
                'user' => $entry->user?->name,
                'ip' => $entry->ip_address,
                'at' => Present::date($entry->created_at, 'M d, g:i:s A'),
                'ago' => $entry->created_at?->diffForHumans(),
            ]);
    }

    /**
     * One security log in full (the Security Logs' View details): what happened and why, the account, the address
     * and device, and what was recorded with it.
     */
    public function details(LogEntry $entry): array
    {
        $entry->loadMissing('user.roles');
        $ip = $entry->ip_address;
        $email = $entry->action === 'login.failed' || $entry->action === 'login.locked' ? $this->emailOf($entry) : null;
        $tried = $email ? User::query()->with('roles')->whereRaw('lower(email) = ?', [$email])->first() : null;
        $lockKey = $email && $ip ? LoginRequest::accountKey($email, $ip) : null;

        return [
            'id' => $entry->id,
            'action' => $entry->action,
            'category' => ActivityLog::CATEGORIES[$entry->category] ?? Str::headline((string) $entry->category),
            'description' => $entry->description,
            'why' => $this->why($entry, $email, $tried),
            'at' => Present::date($entry->created_at, 'l, F d, Y g:i:s A'),
            'ago' => $entry->created_at?->diffForHumans(),
            'account' => $entry->user ? [
                'name' => $entry->user->name,
                'email' => $entry->user->email,
                'role' => $entry->user->roles->first()?->display_name,
                'active' => (bool) $entry->user->activate,
            ] : null,
            'email_tried' => $email,
            'email_tried_exists' => $email ? (bool) $tried : null,
            'ip' => $ip,
            'ip_blocked' => IpBlocklist::isBlocked($ip),
            'ip_locked' => $ip ? RateLimiter::tooManyAttempts(LoginRequest::ipKey($ip), LoginRequest::MAX_IP_ATTEMPTS) : false,
            'account_locked' => $lockKey ? RateLimiter::tooManyAttempts($lockKey, LoginRequest::MAX_ATTEMPTS) : false,
            'device' => UserSessions::device($entry->user_agent),
            'user_agent' => $entry->user_agent,
            'properties' => collect($entry->properties ?? [])->except(['seeded', 'seeded_security'])->map(fn ($value, $key) => ['label' => Str::headline((string) $key), 'value' => is_scalar($value) ? (string) $value : json_encode($value)])->values(),
        ];
    }

    /** Why it happened, in plain words. */
    private function why(LogEntry $entry, ?string $email, ?User $tried): string
    {
        $limit = LoginRequest::MAX_ATTEMPTS;
        $minutes = intdiv(LoginRequest::LOCK_SECONDS, 60);

        return match ($entry->action) {
            'login' => 'The account signed in with the right email and password.',
            'logout' => 'The account signed out, or its session was ended.',
            'login.failed' => $tried
                ? "Someone tried to sign in as {$email} with a wrong password. After {$limit} wrong passwords from the same address, sign-in for this account is locked there for {$minutes} minutes."
                : 'Someone tried to sign in with '.($email ? "{$email}, an email no account has" : 'an email no account has').'. Many of these from one address can mean someone is guessing accounts.',
            'login.locked' => "{$limit} wrong passwords in a row for ".($email ?: 'this account')." from this address: sign-in for it was locked there for {$minutes} minutes, and the administrators were notified.",
            'login.refused' => 'The right password was given, but sign-in was refused: '.Str::lcfirst(Str::after((string) $entry->description, 'Sign-in refused: ')).'.',
            'login.blocked' => 'The right password was given, but the account is already signed in on another device, and it may be signed in on one device at a time.',
            'admin.security.unlock' => 'An administrator unlocked sign-in from the Security Monitor, so it can be tried again at once.',
            'admin.security.block' => 'An administrator blocked an IP address: every request from it is refused.',
            'admin.security.unblock' => 'An administrator unblocked an IP address: its requests are accepted again.',
            'security.blocked-request' => 'A request came from a blocked IP address and was refused (only the first one in each 10 minutes is logged).',
            default => (string) $entry->description,
        };
    }

    /** The email a failed (or locked) sign-in tried: kept with it, or (older entries) from its description. */
    private function emailOf(LogEntry $entry): ?string
    {
        $email = $entry->properties['email'] ?? null;
        $description = (string) $entry->description;
        if (blank($email) && str_starts_with($description, 'Failed sign-in for ')) {
            $email = Str::after($description, 'Failed sign-in for ');
        } elseif (blank($email) && str_starts_with($description, 'Sign-in locked for ')) {
            $email = Str::beforeLast(Str::after($description, 'Sign-in locked for '), ' after ');
        }
        $email = Str::lower(trim((string) $email));

        return $email !== '' && $email !== 'an unknown account' ? $email : null;
    }

    private function minutes(int $seconds): string
    {
        return $seconds >= 60 ? ceil($seconds / 60).' min' : max(1, $seconds).' s';
    }
}
