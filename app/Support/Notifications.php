<?php

namespace App\Support;

use App\Events\NotificationEvent;
use App\Http\Resources\Modules\Shared\NotificationResource;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The header bell's notifications, stored in the notifications table (App\Models\Notification: one row per user, with
 * read_at), sent when
 * something happens:
 * - a Time In / Time Out: to the administrators, whoever created the activity, the program heads of the student's
 *   program, and the student
 * - a sign-in locked after too many failed attempts: to the administrators
 * - maintenance mode turned on, scheduled or turned off: to every account but the administrators
 * - an activity day starting within UPCOMING_HOURS (command notifications:upcoming, every 15 minutes): to the
 *   administrators, its organizer, the program heads of its programs and the students it is open to
 * Each send also tells the users' bells at once over Reverb (App\Events\NotificationEvent).
 */
class Notifications
{
    /** Maintenance mode (App\Support\Maintenance): to every active account but the administrators (who set it). */
    public static function maintenance(string $title, string $body = ''): void
    {
        $users = self::active()->whereDoesntHave('roles', fn ($roles) => $roles->where('name', 'Administrator'))->get(['id']);
        self::send($users, 'maintenance', $title, $body);
    }

    /** How many the bell shows. */
    public const LIMIT = 10;

    /** How many the notifications page shows. */
    public const PAGE_LIMIT = 100;

    /** Activity days starting within this many hours are "starting soon". */
    public const UPCOMING_HOURS = 24;

    /**
     * The user's latest notifications: [{ id, type, title, body, href, time, time_display, read }].
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forUser(?User $user, int $limit = self::LIMIT): array
    {
        if (! $user) {
            return [];
        }

        return NotificationResource::many($user->notifications()->latest()->limit($limit)->get());
    }

    /** How many the user has not read. */
    public static function unreadCount(?User $user): int
    {
        return $user ? $user->unreadNotifications()->count() : 0;
    }

    /**
     * A Time In / Time Out: to the administrators and whoever created the activity (its page), the program heads of
     * the student's program (their activity page) and the student (their history).
     */
    public static function attendanceRecorded(Attendance $attendance, Activity $activity, string $mode): void
    {
        $student = $attendance->user;
        $out = $mode === 'time-out';
        $title = ($student?->name ?? 'A participant').($out ? ' timed out' : ' timed in');

        $staff = self::active()->where(fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->where('name', 'Administrator'))->orWhereKey($activity->organizer_id))
            ->whereKeyNot($attendance->user_id)->get();
        $heads = $student?->program_id
            ? self::active()->whereHas('roles', fn ($roles) => $roles->where('name', 'Program Head'))
                ->whereHas('headedPrograms', fn ($programs) => $programs->whereKey($student->program_id))
                ->whereKeyNot($staff->pluck('id')->all())->get()
            : collect();

        self::send($staff, $mode, $title, $activity->title, route('admin.activities.show', $activity));
        self::send($heads, $mode, $title, $activity->title, route('program-head.activity', $activity));
        if ($student) {
            self::send(collect([$student]), $mode, $out ? 'Your Time Out was recorded' : 'Your Time In was recorded', $activity->title, route('participant.history'));
        }
    }

    /** A sign-in locked after too many failed attempts: to the administrators. */
    public static function signInLocked(string $description): void
    {
        $admins = self::active()->whereHas('roles', fn ($roles) => $roles->where('name', 'Administrator'))->get();

        self::send($admins, 'security', 'Sign-in locked: too many failed attempts', $description, route('admin.activity-logs.index', ['category' => 'auth']));
    }

    /**
     * The activity days starting within UPCOMING_HOURS not reminded of yet (once per day): to the administrators,
     * the activity's organizer, the program heads of the day's programs and the students the day is for. Returns how
     * many days were reminded of.
     */
    public static function remindUpcoming(): int
    {
        $days = ActivitySchedule::query()
            ->whereNull('reminded_at')
            ->whereIn('status', ['pending', 'active'])
            ->whereBetween('starts_at', [now(), now()->addHours(self::UPCOMING_HOURS)])
            ->whereHas('activity', fn ($query) => $query->whereNull('archived_at'))
            ->with('activity.programs')
            ->get();

        foreach ($days as $day) {
            $activity = $day->activity;
            $title = $activity->title.' starts soon';
            $when = 'Starts '.$day->starts_at->format('M d, g:i A');

            $staff = self::active()->where(fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->where('name', 'Administrator'))->orWhereKey($activity->organizer_id))->get();
            $programIds = $activity->audienceOf($day)['program_ids'];
            $heads = self::active()->whereHas('roles', fn ($roles) => $roles->where('name', 'Program Head'))
                ->when($programIds !== [], fn ($query) => $query->whereHas('headedPrograms', fn ($programs) => $programs->whereIn('program.id', $programIds)))
                ->whereKeyNot($staff->pluck('id')->all())->get();
            $students = self::active()->whereHas('roles', fn ($roles) => $roles->where('name', 'Participant'))
                ->with(['program', 'currentEnrollment'])->get()
                ->filter(fn (User $student) => $activity->isEligibleOn($student, $day));

            self::send($staff, 'upcoming', $title, $when, route('admin.activities.show', $activity));
            self::send($heads, 'upcoming', $title, $when, route('program-head.activity', $activity));
            // where that day is held (each day can be somewhere else)
            self::send($students, 'upcoming', $title, $when.($day->location ? ' · '.$day->location : ''), route('participant.activities.show', $activity));

            $day->forceFill(['reminded_at' => now()])->save();
        }

        return $days->count();
    }

    private static function active()
    {
        return User::query()->where('activate', true);
    }

    /**
     * Stores the notification (type: time-in, time-out, upcoming, security; href: the page it opens) for each of
     * these users, then tells their bells over Reverb (a broadcast that fails is only reported).
     */
    private static function send(Collection $users, string $type, string $title, string $body = '', ?string $href = null): void
    {
        if ($users->isEmpty()) {
            return;
        }

        $now = now();
        $users->pluck('id')->chunk(500)->each(fn (Collection $ids) => Notification::insert($ids->map(fn ($id) => [
            'user_id' => $id,
            'type' => $type,
            'title' => mb_substr($title, 0, 255),
            'body' => $body === '' ? null : mb_substr($body, 0, 500),
            'href' => $href,
            'created_at' => $now,
            'updated_at' => $now,
        ])->values()->all()));

        try {
            NotificationEvent::dispatch($users->pluck('id')->map(fn ($id) => (int) $id)->all(), $title, $body);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
