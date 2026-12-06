<?php

namespace App\Support;

use App\Events\MaintenanceEvent;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Maintenance mode (Settings, administrators): on or off, when it runs (starts_at, and ends_at when it ends on its
 * own) and why. While it runs, everyone but the administrators is sent to the maintenance page
 * (App\Http\Middleware\BlockDuringMaintenance), and only administrators can sign in (on their own sign-in page,
 * /admin/login/{password}). Turning it on, changing it or turning it off:
 * - tells every open page at once over Reverb (App\Events\MaintenanceEvent, public channel "maintenance"): a page goes
 *   to the maintenance page when it starts, and back when it ends (pages also time its start and end themselves)
 * - notifies the users (the header bell): its schedule and reason, or that it is over
 * A schedule starts and ends on its own: the scheduler (php artisan maintenance:check, every minute) notices it
 * (sync) and tells the pages and the users. The reason is rich text (HTML, from the text editor); reason_text is it
 * as plain text (notifications, notices).
 */
class Maintenance
{
    public const KEY = 'maintenance';

    /** Whether it was running when last looked at (sync): { active }. */
    public const STATUS_KEY = 'maintenance_status';

    /** The stored state: { enabled, starts_at, ends_at, reason } (dates: ISO 8601). */
    public static function state(): array
    {
        $state = SystemSetting::get(self::KEY, []);

        return [
            'enabled' => (bool) ($state['enabled'] ?? false),
            'starts_at' => $state['starts_at'] ?? null,
            'ends_at' => $state['ends_at'] ?? null,
            'reason' => $state['reason'] ?? null,
        ];
    }

    /** Running now: turned on, started, and not yet ended. */
    public static function active(?Carbon $now = null): bool
    {
        $now ??= now();
        $state = self::state();
        [$start, $end] = [self::date($state['starts_at']), self::date($state['ends_at'])];

        return $state['enabled'] && (! $start || $start->lte($now)) && (! $end || $end->gt($now));
    }

    /** Turned on, but it starts later. */
    public static function scheduled(?Carbon $now = null): bool
    {
        $state = self::state();
        $start = self::date($state['starts_at']);

        return $state['enabled'] && $start !== null && $start->gt($now ?? now());
    }

    /**
     * What the pages get (shared with every page, and sent over Reverb): { enabled, active, scheduled, starts_at,
     * ends_at, reason, starts_display, ends_display, schedule }.
     */
    public static function props(): array
    {
        $state = self::state();
        [$start, $end] = [self::date($state['starts_at']), self::date($state['ends_at'])];
        $over = $end && $end->lte(now());

        return [
            'enabled' => $state['enabled'] && ! $over,
            'active' => self::active(),
            'scheduled' => self::scheduled(),
            'starts_at' => $start?->toIso8601String(),
            'ends_at' => $end?->toIso8601String(),
            'reason' => $state['reason'],
            'reason_text' => self::plain($state['reason']),
            'starts_display' => $start?->format('M d, Y h:i A'),
            'ends_display' => $end?->format('M d, Y h:i A'),
            'schedule' => self::schedule($start, $end),
        ];
    }

    /**
     * Turns it on (now, or from starts_at; until ends_at, or until it is turned off) or changes it, then tells the
     * pages and notifies the users.
     */
    public static function enable(?Carbon $startsAt = null, ?Carbon $endsAt = null, ?string $reason = null, ?User $by = null): void
    {
        SystemSetting::put(self::KEY, [
            'enabled' => true,
            'starts_at' => ($startsAt ?? now())->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'reason' => filled($reason) ? $reason : null,
        ], $by);

        $props = self::props();
        self::remember($props['active']);
        self::broadcast();
        Notifications::maintenance(
            $props['active'] ? 'The system is under maintenance' : 'Scheduled maintenance: '.$props['schedule'],
            trim(($props['active'] && $props['ends_at'] ? 'Until '.$props['ends_display'].'. ' : '').($props['reason_text'] ?? '')),
        );
    }

    /** Turns it off (it was running or scheduled: the users are told), then tells the pages. */
    public static function disable(?User $by = null): void
    {
        $was = self::props();
        SystemSetting::put(self::KEY, [...self::state(), 'enabled' => false], $by);
        self::remember(false);
        self::broadcast();

        if ($was['active']) {
            Notifications::maintenance('Maintenance is over', 'The system is available again.');
        } elseif ($was['scheduled']) {
            Notifications::maintenance('Scheduled maintenance cancelled', 'The maintenance planned for '.$was['schedule'].' will not take place.');
        }
    }

    /**
     * The scheduler (maintenance:check, every minute): a schedule that started or ended since it last looked is told
     * to the open pages and the users. Returns what happened: 'started', 'ended' or null.
     */
    public static function sync(): ?string
    {
        $active = self::active();
        $was = (bool) (SystemSetting::get(self::STATUS_KEY, [])['active'] ?? false);
        if ($active === $was) {
            return null;
        }

        self::remember($active);
        self::broadcast();
        $props = self::props();
        if ($active) {
            Notifications::maintenance('The system is now under maintenance', trim(($props['ends_display'] ? 'Until '.$props['ends_display'].'. ' : '').($props['reason_text'] ?? '')));
        } else {
            Notifications::maintenance('Maintenance is over', 'The system is available again.');
        }

        return $active ? 'started' : 'ended';
    }

    private static function remember(bool $active): void
    {
        SystemSetting::put(self::STATUS_KEY, ['active' => $active]);
    }

    /** The reason (HTML) as plain text. */
    private static function plain(?string $html): ?string
    {
        if (blank($html)) {
            return null;
        }
        $text = html_entity_decode(strip_tags(preg_replace('/<\/(p|li|h[1-6])>|<br\s*\/?>/i', ' ', $html)), ENT_QUOTES | ENT_HTML5);
        $text = trim(preg_replace('/\s+/u', ' ', $text));

        return $text === '' ? null : $text;
    }

    /** Tells every open page (a broadcast that fails is only reported). */
    public static function broadcast(): void
    {
        try {
            MaintenanceEvent::dispatch(self::props());
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** "Dec 07, 2026 08:00 AM - 10:00 AM", or "from ..." / "until ...". */
    private static function schedule(?Carbon $start, ?Carbon $end): ?string
    {
        if (! $start && ! $end) {
            return null;
        }
        if (! $end) {
            return 'from '.$start->format('M d, Y h:i A').' until further notice';
        }
        if (! $start) {
            return 'until '.$end->format('M d, Y h:i A');
        }

        return $start->format('M d, Y h:i A').' - '.($start->isSameDay($end) ? $end->format('h:i A') : $end->format('M d, Y h:i A'));
    }

    private static function date(?string $value): ?Carbon
    {
        return $value ? Carbon::parse($value)->setTimezone(config('app.timezone')) : null;
    }
}
