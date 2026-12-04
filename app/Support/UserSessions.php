<?php

namespace App\Support;

use App\Models\SessionRevokeRequest;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Signed-in sessions (the database session driver's `sessions` table).
 * A participant may be signed in on one device at a time: a session counts while it was used within the session
 * lifetime (config session.lifetime). Administrators view and revoke them (Admin\SessionController).
 */
class UserSessions
{
    /** How long a refused sign-in may ask an administrator to revoke the other session. */
    public const REQUEST_TOKEN_MINUTES = 15;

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
        return $user->hasRole('Participant') && ! $user->hasRole(['Administrator', 'Activity Manager', 'Program Head']);
    }

    /** A short-lived token, given with a refused sign-in, that lets the participant ask for the revoke. */
    public static function requestToken(User $user): string
    {
        return Crypt::encryptString(json_encode(['user' => $user->id, 'until' => now()->addMinutes(self::REQUEST_TOKEN_MINUTES)->getTimestamp()]));
    }

    /** The account a request token is for, or null when it is changed, made up or expired. */
    public static function userFromToken(?string $token): ?User
    {
        try {
            $data = json_decode(Crypt::decryptString((string) $token), true);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($data) || ! isset($data['user'], $data['until']) || Carbon::createFromTimestamp($data['until'])->isPast()) {
            return null;
        }

        return User::find($data['user']);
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

    /** The pending request of the user, if any. */
    public static function pendingRequest(User $user): ?SessionRevokeRequest
    {
        return SessionRevokeRequest::pending()->where('user_id', $user->id)->latest('id')->first();
    }
}
