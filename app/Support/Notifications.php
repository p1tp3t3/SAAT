<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\ActivityLog;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\DismissedNotification;
use App\Models\SessionRevokeRequest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The header bell's notifications, built from what already happened (no notifications table):
 * - administrators / activity managers: recent Time In / Time Out and activities starting soon
 *   (activity managers only for their own activities); administrators also get a security alert when someone
 *   reaches the sign-in limit (single failed sign-ins are only in the activity log, not notified)
 * - program heads: Time In / Time Out of their program's students and activities open to it starting soon
 * - participants: activities they can join that start soon, and their own recorded attendance
 */
class Notifications
{
    public const LIMIT = 10;

    /** Recent activity is looked back this far. */
    public const LOOKBACK_DAYS = 3;

    /** The notifications page shows more, from further back. */
    public const PAGE_LIMIT = 100;

    public const PAGE_LOOKBACK_DAYS = 30;

    /** Activities starting within this many hours count as "starting soon". */
    public const UPCOMING_HOURS = 24;

    /**
     * @return array<int, array{id: string, type: string, title: string, body: string, time: string, time_display: string, href: ?string}>
     */
    public static function forUser(?User $user, int $limit = self::LIMIT, int $lookbackDays = self::LOOKBACK_DAYS): array
    {
        if (! $user) {
            return [];
        }

        // the ones the user deleted are left out (fetch that many more so the list stays full)
        $dismissed = DismissedNotification::where('user_id', $user->id)->pluck('notification_id')->flip();
        $fetch = $limit + $dismissed->count();

        $items = match (true) {
            $user->hasRole('Administrator') => self::forStaff($user, $fetch, $lookbackDays)->concat(self::forAdmin($fetch, $lookbackDays)),
            $user->hasRole('Activity Manager') => self::forStaff($user, $fetch, $lookbackDays),
            $user->hasRole('Program Head') => self::forProgramHead($user, $fetch, $lookbackDays),
            default => self::forParticipant($user, $fetch, $lookbackDays),
        };

        return $items
            ->reject(fn (array $item) => $dismissed->has($item['id']))
            ->sortByDesc('time')
            ->take($limit)
            ->values()
            ->map(fn (array $item) => [
                ...$item,
                'time' => $item['time']->toIso8601String(),
                'time_display' => $item['time']->diffForHumans(),
            ])
            ->all();
    }

    /**
     * Participants asking to sign their other device out, and sign-ins locked after too many failed attempts
     * (someone guessing a password). Single failed or refused sign-ins are not notified.
     */
    private static function forAdmin(int $limit, int $lookbackDays): Collection
    {
        $requests = SessionRevokeRequest::pending()
            ->with('user:id,name')
            ->latest('updated_at')
            ->limit($limit)
            ->get()
            // the other device signed out meanwhile: nothing left to do
            ->filter(fn (SessionRevokeRequest $request) => $request->user && UserSessions::hasActive($request->user))
            ->map(fn (SessionRevokeRequest $request) => [
                'id' => 'session-request-'.$request->id.'-'.$request->updated_at->getTimestamp(),
                'type' => 'session',
                'title' => ($request->user?->name ?? 'A participant').' asks to sign out their other device',
                'body' => 'Could not sign in on '.UserSessions::device($request->user_agent),
                'time' => Carbon::parse($request->updated_at),
                'href' => route('admin.sessions.index'),
            ]);

        return $requests->concat(ActivityLog::query()
            ->where('action', 'login.locked')
            ->where('created_at', '>=', now()->subDays($lookbackDays))
            ->latest('created_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (ActivityLog $entry) => [
                'id' => 'security-'.$entry->id,
                'type' => 'security',
                'title' => 'Sign-in locked: too many failed attempts',
                'body' => trim($entry->description.($entry->ip_address ? ' · '.$entry->ip_address : '')),
                'time' => Carbon::parse($entry->created_at),
                'href' => route('admin.activity-logs.index', ['category' => 'auth']),
            ]));
    }

    private static function forStaff(User $user, int $limit, int $lookbackDays): Collection
    {
        $managerId = $user->hasRole('Administrator') ? null : $user->id;
        $since = now()->subDays($lookbackDays);

        $attendance = Attendance::query()
            ->with(['user:id,name', 'activity:id,title'])
            ->whereHas('activity', fn ($query) => $query->when($managerId, fn ($scope) => $scope->where('manager_id', $managerId)))
            ->where(fn ($query) => $query->where('check_in_time', '>=', $since)->orWhere('check_out_time', '>=', $since))
            ->latest('updated_at')
            ->limit($limit)
            ->get()
            ->map(function (Attendance $row) {
                $out = $row->check_out_time !== null;

                return [
                    'id' => 'attendance-'.$row->id.($out ? '-out' : '-in'),
                    'type' => $out ? 'time-out' : 'time-in',
                    'title' => ($row->user?->name ?? 'A participant').($out ? ' timed out' : ' timed in'),
                    'body' => $row->activity?->title ?? 'Activity',
                    'time' => Carbon::parse($out ? $row->check_out_time : $row->check_in_time),
                    'href' => $row->activity ? route('admin.activities.show', RouteKey::encode((int) $row->activity_id, 'activity')) : null,
                ];
            });

        $upcoming = Activity::query()
            ->notArchived()
            ->when($managerId, fn ($query) => $query->where('manager_id', $managerId))
            ->startingBetween(now(), now()->addHours(self::UPCOMING_HOURS))
            ->status(['pending', 'active'])
            ->orderByStart()
            ->limit(5)
            ->get()
            ->map(fn (Activity $activity) => [
                'id' => 'upcoming-'.$activity->id,
                'type' => 'upcoming',
                'title' => $activity->title.' starts soon',
                'body' => 'Starts '.self::nextDay($activity)->starts_at->format('M d, g:i A'),
                'time' => self::enteredWindow($activity),
                'href' => route('admin.activities.show', $activity),
            ]);

        return $attendance->concat($upcoming);
    }

    /**
     * When an activity became "starting soon" (or was created, if later): a fixed time, so a
     * read notification stays read on the next page load.
     */
    private static function enteredWindow(Activity $activity): Carbon
    {
        $windowStart = Carbon::parse(self::nextDay($activity)->starts_at)->subHours(self::UPCOMING_HOURS);

        return Carbon::parse($activity->created_at)->max($windowStart);
    }

    /** The day of an activity that starts soon (its next day to start; an activity of several days has one per day). */
    private static function nextDay(Activity $activity): ActivitySchedule
    {
        return $activity->days()->first(fn (ActivitySchedule $day) => $day->starts_at->gte(now())) ?? $activity->days()->last();
    }

    /** Time In / Time Out of the students of the head's programs, and activities open to them that start soon. */
    private static function forProgramHead(User $user, int $limit, int $lookbackDays): Collection
    {
        $programIds = $user->headedProgramIds();
        if ($programIds === []) {
            return collect();
        }

        $since = now()->subDays($lookbackDays);

        $attendance = Attendance::query()
            ->with(['user:id,name', 'activity:id,title'])
            ->whereHas('user', fn ($query) => $query->inPrograms($programIds))
            ->where(fn ($query) => $query->where('check_in_time', '>=', $since)->orWhere('check_out_time', '>=', $since))
            ->latest('updated_at')
            ->limit($limit)
            ->get()
            ->map(function (Attendance $row) {
                $out = $row->check_out_time !== null;

                return [
                    'id' => 'attendance-'.$row->id.($out ? '-out' : '-in'),
                    'type' => $out ? 'time-out' : 'time-in',
                    'title' => ($row->user?->name ?? 'A student').($out ? ' timed out' : ' timed in'),
                    'body' => $row->activity?->title ?? 'Activity',
                    'time' => Carbon::parse($out ? $row->check_out_time : $row->check_in_time),
                    'href' => $row->activity ? route('program-head.activity', RouteKey::encode((int) $row->activity_id, 'activity')) : null,
                ];
            });

        $upcoming = Activity::query()
            ->notArchived()
            ->forPrograms($programIds)
            ->startingBetween(now(), now()->addHours(self::UPCOMING_HOURS))
            ->status(['pending', 'active'])
            ->orderByStart()
            ->limit(5)
            ->get()
            ->map(fn (Activity $activity) => [
                'id' => 'upcoming-'.$activity->id,
                'type' => 'upcoming',
                'title' => $activity->title.' starts soon',
                'body' => 'Starts '.self::nextDay($activity)->starts_at->format('M d, g:i A'),
                'time' => self::enteredWindow($activity),
                'href' => route('program-head.activity', $activity),
            ]);

        return $attendance->concat($upcoming);
    }

    private static function forParticipant(User $user, int $limit, int $lookbackDays): Collection
    {
        $since = now()->subDays($lookbackDays);

        $upcoming = Activity::query()
            ->notArchived()
            ->availableTo($user)
            ->startingBetween(now(), now()->addHours(self::UPCOMING_HOURS))
            ->status(['pending', 'active'])
            ->orderByStart()
            ->limit(5)
            ->get()
            ->map(function (Activity $activity) {
                $day = self::nextDay($activity);

                return [
                    'id' => 'upcoming-'.$activity->id,
                    'type' => 'upcoming',
                    'title' => $activity->title.' starts soon',
                    // where that day is held (each day can be somewhere else)
                    'body' => 'Starts '.$day->starts_at->format('M d, g:i A').($day->location ? ' · '.$day->location : ''),
                    'time' => self::enteredWindow($activity),
                    'href' => route('participant.activities.show', $activity),
                ];
            });

        $attendance = Attendance::query()
            ->with('activity:id,title')
            ->where('user_id', $user->id)
            ->where(fn ($query) => $query->where('check_in_time', '>=', $since)->orWhere('check_out_time', '>=', $since))
            ->latest('updated_at')
            ->limit($limit)
            ->get()
            ->map(function (Attendance $row) {
                $out = $row->check_out_time !== null;

                return [
                    'id' => 'mine-'.$row->id.($out ? '-out' : '-in'),
                    'type' => $out ? 'time-out' : 'time-in',
                    'title' => $out ? 'Your Time Out was recorded' : 'Your Time In was recorded',
                    'body' => $row->activity?->title ?? 'Activity',
                    'time' => Carbon::parse($out ? $row->check_out_time : $row->check_in_time),
                    'href' => route('participant.history'),
                ];
            });

        return $upcoming->concat($attendance);
    }
}
