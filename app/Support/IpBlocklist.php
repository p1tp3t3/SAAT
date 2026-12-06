<?php

namespace App\Support;

use App\Models\BlockedIp;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * IP addresses blocked by an administrator (System > Security Monitor), kept in the blocked_ips table (BlockedIp):
 * every request from one is refused (BlockBlockedIps) until it is unblocked or its block ends. Every request checks
 * the list, so it is read through the cache (a change clears it). Before the table is migrated, nothing is blocked.
 * Locked out yourself? php artisan security:unblock {ip} (or --all).
 */
class IpBlocklist
{
    /** The block lengths offered (minutes; null: until unblocked). */
    public const DURATIONS = ['60' => '1 hour', '1440' => '24 hours', '10080' => '7 days', 'forever' => 'Until unblocked'];

    private const CACHE_KEY = 'blocked_ips';

    /**
     * The blocks in force, newest first: [{ ip, blocked_by (name), blocked_at, expires_at }] (ISO dates).
     * A block that ends drops out on its own (the cached list is filtered on every read).
     */
    public static function all(): Collection
    {
        try {
            $blocks = Cache::rememberForever(self::CACHE_KEY, fn () => Schema::hasTable('blocked_ips')
                ? BlockedIp::query()->with('blocker.profile')->latest()->get()->map(fn (BlockedIp $block) => [
                    'ip' => $block->ip_address,
                    'blocked_by' => $block->blocker?->name,
                    'blocked_at' => $block->created_at?->toIso8601String(),
                    'expires_at' => $block->expires_at?->toIso8601String(),
                ])->all()
                : []);
        } catch (Throwable) {
            return collect();
        }

        return collect($blocks)
            ->reject(fn (array $block) => filled($block['expires_at']) && Carbon::parse($block['expires_at'])->isPast())
            ->values();
    }

    public static function isBlocked(?string $ip): bool
    {
        return filled($ip) && self::all()->contains('ip', $ip);
    }

    /**
     * Blocks an IP (again: the new length replaces the old). minutes: null blocks it until it is unblocked. at: when
     * it was blocked (default now; the seeder's).
     */
    public static function block(string $ip, ?int $minutes, ?User $by = null, ?Carbon $at = null): void
    {
        $at ??= now();
        $block = BlockedIp::query()->firstOrNew(['ip_address' => $ip]);
        $block->fill([
            'blocked_by' => $by?->id,
            'expires_at' => $minutes ? $at->copy()->addMinutes($minutes) : null,
        ]);
        $block->created_at = $at;
        $block->save();

        self::forget();
    }

    /** Returns whether it was blocked (in force). */
    public static function unblock(string $ip, ?User $by = null): bool
    {
        $wasBlocked = self::isBlocked($ip);
        BlockedIp::query()->where('ip_address', $ip)->delete();
        self::forget();

        return $wasBlocked;
    }

    /** Unblocks every address; returns how many were blocked. */
    public static function clear(?User $by = null): int
    {
        $count = self::all()->count();
        BlockedIp::query()->delete();
        self::forget();

        return $count;
    }

    /** Ended blocks are only skipped when read; this removes their rows (the scheduler, daily). */
    public static function prune(): int
    {
        $count = BlockedIp::query()->whereNotNull('expires_at')->where('expires_at', '<=', now())->delete();
        self::forget();

        return $count;
    }

    /** What the Security Monitor lists. */
    public static function forDisplay(): array
    {
        return self::all()->map(fn (array $block) => [
            'ip' => $block['ip'],
            'blocked_by' => $block['blocked_by'],
            'blocked_at' => $block['blocked_at'] ? Present::date(Carbon::parse($block['blocked_at']), 'M d, Y g:i A') : null,
            'expires' => filled($block['expires_at'])
                ? Present::date(Carbon::parse($block['expires_at']), 'M d, Y g:i A').' ('.Carbon::parse($block['expires_at'])->diffForHumans().')'
                : 'Until unblocked',
        ])->all();
    }

    private static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
