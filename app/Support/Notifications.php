<?php

namespace App\Support;

use App\Events\NotificationEvent;
use App\Http\Resources\Modules\Shared\NotificationResource;
use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\AttendanceRequest;
use App\Models\Enrollment;
use App\Models\Notification;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AttendanceAnalysisService;
use Illuminate\Support\Collection;

/**
 * The header bell's notifications, stored in the notifications table (App\Models\Notification: one row per user, with
 * read_at), sent when
 * something happens:
 * - a sign-in locked after too many failed attempts: to the administrators
 * - attendance sent at the kiosk by ID number: to the organizers who approve or reject it; once reviewed, to the
 *   student (approved, or rejected with the reason)
 * - an activity changed (the date, time or venue of a day still to come) or cancelled: to the students those days
 *   are for and the program heads of their programs
 * - a student's rolling average falling below the threshold (command notifications:attendance-alerts, daily): to the
 *   program heads of their program, once each time it falls
 * - maintenance mode turned on, scheduled or turned off: to every account but the administrators
 * - an activity day starting within UPCOMING_HOURS (command notifications:upcoming, every 15 minutes): to the
 *   administrators, its organizer, the program heads of its programs and the students it is open to
 * Each send also tells the users' bells at once over Reverb (App\Events\NotificationEvent). Old ones are deleted
 * (command notifications:prune, daily: read ones after KEEP_READ_DAYS, every one after KEEP_DAYS).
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

    /** Read notifications are kept this many days (prune). */
    public const KEEP_READ_DAYS = 60;

    /** Every notification, read or not, is kept this many days (prune). */
    public const KEEP_DAYS = 180;

    /** The students already alerted as below the threshold (attendanceAlerts): their ids, in system_settings. */
    private const ALERTED_KEY = 'attendance_alerted_students';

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

    /** A sign-in locked after too many failed attempts: to the administrators. */
    public static function signInLocked(string $description): void
    {
        $admins = self::active()->whereHas('roles', fn ($roles) => $roles->where('name', 'Administrator'))->get();

        self::send($admins, 'security', 'Sign-in locked: too many failed attempts', $description, route('admin.activity-logs.index', ['category' => 'auth']));
    }

    /**
     * Attendance sent at the kiosk by ID number is waiting: to the one who created the activity (they review it); an
     * administrator's, to the activity organizers. Only for the first one waiting at an activity (many students can send theirs at once).
     */
    public static function attendanceRequested(ActivitySchedule $activity): void
    {
        $byAdministrator = (bool) $activity->series?->organizer?->hasRole('Administrator');
        $reviewers = self::active()
            ->when($byAdministrator,
                fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->where('name', 'Activity Organizer')),
                fn ($query) => $query->whereKey($activity->organizer_id))
            ->get(['id']);

        self::send($reviewers, 'attendance', 'Attendance requests to review', $activity->title, route('attendance-requests.index'));
    }

    /** A student's attendance request was approved or rejected: to the student. */
    public static function requestReviewed(AttendanceRequest $request): void
    {
        $activity = $request->day?->activity;
        $student = self::active()->whereKey($request->user_id)->get(['id']);
        $approved = $request->status === 'approved';
        $body = trim(($activity?->title ?? '').(! $approved && $request->reason ? ' · Reason: '.$request->reason : ''), ' ·');

        self::send($student, 'attendance', "Your {$request->modeLabel()} was ".($approved ? 'approved' : 'rejected'), $body, $activity ? route('student.activities.show', $activity) : null);
    }

    /**
     * The days of an activity still to come, as the students see them (slot => date, times and venue): taken before a
     * change, then given to activityChanged.
     *
     * @return array<string, string>
     */
    public static function upcomingSchedule(ActivitySchedule $activity): array
    {
        return $activity->activityDays()->get()
            ->filter(fn (ActivityDay $day) => $day->starts_at?->isFuture() && $day->status !== 'cancelled')
            ->mapWithKeys(fn (ActivityDay $day) => [$day->slot() => $day->starts_at->format('M d, g:i A').' – '.$day->ends_at?->format('g:i A').($day->location ? ' · '.$day->location : '')])
            ->all();
    }

    /** An activity's days still to come were changed (date, time or venue; days added or removed): told when they differ from before. */
    public static function activityChanged(ActivitySchedule $activity, array $before): void
    {
        $after = self::upcomingSchedule($activity);
        if ($after === $before || $after === []) {
            return;
        }

        $days = $activity->activityDays()->get()->filter(fn (ActivityDay $day) => isset($after[$day->slot()]));
        $body = count($after) === 1 ? 'Now '.reset($after) : 'The date, time or venue changed. Open it to see the new schedule.';
        self::toAudience($activity, $days, $activity->title.' was changed', $body);
    }

    /** Days of an activity were cancelled: the ones still to come are told to their students. */
    public static function activityCancelled(ActivitySchedule $activity, Collection $days): void
    {
        $days = $days->filter(fn (ActivityDay $day) => $day->starts_at?->isFuture())->values();
        if ($days->isEmpty()) {
            return;
        }

        $label = $days->count() === 1 ? $activity->dayLabel($days->first()) : null;
        $title = $activity->title.($label ? ': '.$label : '').' was cancelled';
        $body = $days->map(fn (ActivityDay $day) => $day->starts_at->format('M d, g:i A'))->join(', ');
        self::toAudience($activity, $days, $title, $body);
    }

    /** To the students these days are for and the program heads of their programs (not the one who made the change). */
    private static function toAudience(ActivitySchedule $activity, Collection $days, string $title, string $body): void
    {
        $students = self::active()->whereHas('roles', fn ($roles) => $roles->where('name', 'Student'))
            ->with(['program', 'enrollments'])->get()
            ->filter(fn (User $student) => $days->contains(fn (ActivityDay $day) => $activity->isEligibleOn($student, $day)));
        $programIds = $students->pluck('program_id')->filter()->unique()->values()->all();
        $heads = $programIds === [] ? collect() : self::active()->whereHas('roles', fn ($roles) => $roles->where('name', 'Program Head'))
            ->whereHas('headedPrograms', fn ($programs) => $programs->whereIn('program.id', $programIds))
            ->whereKeyNot(array_filter([auth()->id()]))->get(['id']);

        self::send($students, 'activity', $title, $body, route('student.activities.show', $activity));
        self::send($heads, 'activity', $title, $body, route('program-head.activity', $activity));
    }

    /**
     * Students whose rolling average is below the threshold and who were not below it at the last check: to the
     * program heads of their program. Returns how many students were alerted of.
     */
    public static function attendanceAlerts(): int
    {
        $below = app(AttendanceAnalysisService::class)->dashboardAnalyses()->filter(fn (array $analysis) => $analysis['below_threshold']);
        $alerted = array_map('intval', (array) SystemSetting::get(self::ALERTED_KEY, []));
        $new = $below->reject(fn (array $analysis) => in_array((int) $analysis['user']->id, $alerted, true));
        $threshold = round((float) config('attendance_analysis.alert_threshold', 75));

        foreach ($new as $analysis) {
            $student = $analysis['user'];
            $heads = $student->program_id ? self::active()->whereHas('roles', fn ($roles) => $roles->where('name', 'Program Head'))
                ->whereHas('headedPrograms', fn ($programs) => $programs->where('program.id', $student->program_id))->get(['id']) : collect();
            $standing = trim(($student->program?->abbreviation ?? '').' '.Enrollment::levelLabel($student->currentEnrollment));

            self::send($heads, 'alert', "{$student->name} is below {$threshold}% attendance", "Rolling average {$analysis['rolling_attendance']}%".($standing !== '' ? ' · '.$standing : ''),
                route('students.profile', ['user' => $student->id, 'tab' => 'analytics']));
        }

        // those still below are not alerted of again; one who goes back up is, if they fall again
        SystemSetting::put(self::ALERTED_KEY, $below->map(fn (array $analysis) => (int) $analysis['user']->id)->values()->all());

        return $new->count();
    }

    /** Deletes old notifications: read ones after KEEP_READ_DAYS, every one after KEEP_DAYS. Returns how many. */
    public static function prune(): int
    {
        return Notification::query()
            ->where(fn ($query) => $query->where(fn ($read) => $read->whereNotNull('read_at')->where('created_at', '<', now()->subDays(self::KEEP_READ_DAYS)))
                ->orWhere('created_at', '<', now()->subDays(self::KEEP_DAYS)))
            ->delete();
    }

    /**
     * The activity days starting within UPCOMING_HOURS not reminded of yet (once per day): to the administrators,
     * the activity's organizer, the program heads of the day's programs and the students the day is for. Returns how
     * many days were reminded of.
     */
    public static function remindUpcoming(): int
    {
        $days = ActivityDay::query()
            ->whereNull('reminded_at')
            ->whereIn('status', ['pending', 'active'])
            ->whereBetween('starts_at', [now(), now()->addHours(self::UPCOMING_HOURS)])
            ->whereHas('activity', fn ($query) => $query->notArchived())
            ->with('activity.programs')
            ->get();

        foreach ($days as $day) {
            $activity = $day->activity;
            $title = $activity->title.' starts soon';
            $when = 'Starts '.$day->starts_at->format('M d, g:i A');

            // its organizer (not the administrators: system administrators, who see no activities)
            $staff = self::active()->whereKey($activity->organizer_id)->whereDoesntHave('roles', fn ($roles) => $roles->where('name', 'Administrator'))->get();
            $programIds = $activity->audienceOf($day)['program_ids'];
            $heads = self::active()->whereHas('roles', fn ($roles) => $roles->where('name', 'Program Head'))
                ->when($programIds !== [], fn ($query) => $query->whereHas('headedPrograms', fn ($programs) => $programs->whereIn('program.id', $programIds)))
                ->whereKeyNot($staff->pluck('id')->all())->get();
            $students = self::active()->whereHas('roles', fn ($roles) => $roles->where('name', 'Student'))
                ->with(['program', 'enrollments'])->get()
                ->filter(fn (User $student) => $activity->isEligibleOn($student, $day));

            self::send($staff, 'upcoming', $title, $when, route('activities.show', $activity));
            self::send($heads, 'upcoming', $title, $when, route('program-head.activity', $activity));
            // where that day is held (each day can be somewhere else)
            self::send($students, 'upcoming', $title, $when.($day->location ? ' · '.$day->location : ''), route('student.activities.show', $activity));

            $day->forceFill(['reminded_at' => now()])->save();
        }

        return $days->count();
    }

    private static function active()
    {
        return User::query()->where('activate', true);
    }

    /**
     * Stores the notification (type: upcoming, attendance, activity, alert, maintenance, security; href: the page it opens) for each of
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
