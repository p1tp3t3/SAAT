<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Signed-in sessions (the database session driver's `sessions` table).
 * A participant may be signed in on one device at a time: a session counts while it was used within the session
 * lifetime (config session.lifetime). Administrators view and revoke them (Admin\SessionController).
 */
class UserSessions
{
    public const CONFLICT_MESSAGE = 'Your account is already signed in on another device. Sign out there first, or ask the administrator to sign that device out.';

    /** The sessions still in use (of everyone, or of one user). */
    public static function active(?User $user = null): Builder
    {
        return DB::table(config('session.table', 'sessions'))
            ->whereNotNull('user_id')
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime', 120))->getTimestamp())
            ->when($user, fn (Builder $query) => $query->where('user_id', $user->id));
    }

    /** Whether the user is signed in somewhere (other than the session $exceptId). */
    public static function hasActive(User $user, ?string $exceptId = null): bool
    {
        return self::active($user)->when($exceptId, fn (Builder $query) => $query->where('id', '!=', $exceptId))->exists();
    }

    /**
     * Signs the user out everywhere: their sessions are deleted, and their "remember me" token is replaced so a
     * remembered device cannot sign back in by itself. Returns how many sessions were ended.
     */
    public static function revoke(User $user): int
    {
        $ended = DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        return $ended;
    }

    /** Only participants are held to one device. */
    public static function limitedToOneDevice(User $user): bool
    {
        return $user->hasRole('Participant') && ! $user->hasRole(['Administrator', 'Activity Organizer', 'Program Head']);
    }

    /** "Chrome on Windows", from a user agent. */
    public static function device(?string $userAgent): string
    {
        $agent = (string) $userAgent;
        if ($agent === '') {
            return 'Unknown device';
        }

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $system = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $system ? "{$browser} on {$system}" : $browser;
    }
}
