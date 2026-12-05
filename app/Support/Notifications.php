<?php

namespace App\Support;

use App\Events\NotificationEvent;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\User;
use App\Notifications\SaatNotification;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * The header bell's notifications, stored in the notifications table (one row per user, with read_at), sent when
 * something happens:
 * - a Time In / Time Out: to the administrators, whoever created the activity, the program heads of the student's
 *   program, and the student
 * - a sign-in locked after too many failed attempts: to the administrators
 * - an activity day starting within UPCOMING_HOURS (command notifications:upcoming, every 15 minutes): to the
 *   administrators, its organizer, the program heads of its programs and the students it is open to
 * Each send also tells the users' bells at once over Reverb (App\Events\NotificationEvent).
 */
class Notifications
{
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

        return $user->notifications()->latest()->limit($limit)->get()
            ->map(fn (DatabaseNotification $notification) => [
                'id' => $notification->id,
                'type' => $notification->data['type'] ?? 'info',
                'title' => $notification->data['title'] ?? '',
                'body' => $notification->data['body'] ?? '',
                'href' => $notification->data['href'] ?? null,
                'time' => $notification->created_at->toIso8601String(),
                'time_display' => $notification->created_at->diffForHumans(),
                'read' => $notification->read_at !== null,
            ])
            ->values()
            ->all();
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

        self::send($staff, new SaatNotification($mode, $title, $activity->title, route('admin.activities.show', $activity)));
        self::send($heads, new SaatNotification($mode, $title, $activity->title, route('program-head.activity', $activity)));
        if ($student) {
            self::send(collect([$student]), new SaatNotification($mode, $out ? 'Your Time Out was recorded' : 'Your Time In was recorded', $activity->title, route('participant.history')));
        }
    }

    /** A sign-in locked after too many failed attempts: to the administrators. */
    public static function signInLocked(string $description): void
    {
        $admins = self::active()->whereHas('roles', fn ($roles) => $roles->where('name', 'Administrator'))->get();

        self::send($admins, new SaatNotification('security', 'Sign-in locked: too many failed attempts', $description, route('admin.activity-logs.index', ['category' => 'auth'])));
    }

    /**
     * The activity days starting within UPCOMING_HOURS not reminded of yet (once per day): to the administrators,
     * the activity's organizer, the program heads of its programs and the students it is open to. Returns how many
     * days were reminded of.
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
            $programIds = $activity->programIds();
            $heads = self::active()->whereHas('roles', fn ($roles) => $roles->where('name', 'Program Head'))
                ->when($programIds !== [], fn ($query) => $query->whereHas('headedPrograms', fn ($programs) => $programs->whereIn('program.id', $programIds)))
                ->whereKeyNot($staff->pluck('id')->all())->get();
            $students = self::active()->whereHas('roles', fn ($roles) => $roles->where('name', 'Participant'))
                ->with(['program', 'currentEnrollment'])->get()
                ->filter(fn (User $student) => $activity->isEligibleFor($student));

            self::send($staff, new SaatNotification('upcoming', $title, $when, route('admin.activities.show', $activity)));
            self::send($heads, new SaatNotification('upcoming', $title, $when, route('program-head.activity', $activity)));
            // where that day is held (each day can be somewhere else)
            self::send($students, new SaatNotification('upcoming', $title, $when.($day->location ? ' · '.$day->location : ''), route('participant.activities.show', $activity)));

            $day->forceFill(['reminded_at' => now()])->save();
        }

        return $days->count();
    }

    private static function active()
    {
        return User::query()->where('activate', true);
    }

    /** Stores the notification for these users, then tells their bells over Reverb (a broadcast that fails is only reported). */
    private static function send(Collection $users, SaatNotification $notification): void
    {
        if ($users->isEmpty()) {
            return;
        }

        Notification::send($users, $notification);

        try {
            NotificationEvent::dispatch($users->pluck('id')->map(fn ($id) => (int) $id)->all(), $notification->title, $notification->body);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
