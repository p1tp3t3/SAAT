<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\ActivityLog as Entry;
use App\Models\ActivitySchedule;
use App\Models\AttendanceRequest;
use App\Models\Program;
use App\Models\SchoolYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * The users' activity log: who did what, when and from where. LogUserActivity records every change people make
 * (by its route, below); the auth listeners record sign-ins, sign-outs and failed sign-ins.
 */
class ActivityLog
{
    public const CATEGORIES = [
        'auth' => 'Sign-in',
        'users' => 'Users',
        'imports' => 'Imports',
        'activities' => 'Activities',
        'attendance' => 'Attendance',
        'programs' => 'Programs',
        'settings' => 'Settings',
        'profile' => 'Profile',
        'notifications' => 'Notifications',
        'sessions' => 'Sessions',
        'other' => 'Other',
    ];

    /** What each change is: route name => [category, what was done]. Unlisted routes are logged too ("other"). */
    public const ACTIONS = [
        'admin.activities.store' => ['activities', 'Created activity'],
        'admin.activities.update' => ['activities', 'Updated activity'],
        'admin.activities.destroy' => ['activities', 'Deleted a schedule of activity'],
        'admin.activities.series.store' => ['activities', 'Created activity'],
        'admin.activities.series.update' => ['activities', 'Renamed activity to'],
        'admin.activities.series.archive' => ['activities', 'Archived activity'],
        'admin.activities.series.restore' => ['activities', 'Restored activity'],
        'admin.activities.series.destroy' => ['activities', 'Deleted activity'],
        'admin.activities.activate' => ['activities', 'Activated activity'],
        'admin.activities.force-start' => ['activities', 'Force-started activity'],
        'admin.activities.force-stop' => ['activities', 'Force-stopped activity'],
        'admin.activities.complete' => ['activities', 'Completed activity'],
        'admin.activities.cancel' => ['activities', 'Cancelled activity'],
        'admin.activities.kiosks.store' => ['activities', 'Added a kiosk to activity'],
        'admin.activities.kiosks.disconnect' => ['activities', 'Disconnected a kiosk of activity'],
        'admin.activities.kiosks.destroy' => ['activities', 'Deleted a kiosk of activity'],
        'activities.attendance.scan' => ['attendance', 'Recorded attendance at'],
        'admin.activities.attendance.scan' => ['attendance', 'Recorded attendance at'],
        'admin.attendance-requests.approve' => ['attendance', 'Approved the attendance request of'],
        'admin.attendance-requests.reject' => ['attendance', 'Rejected the attendance request of'],
        'admin.programs.store' => ['programs', 'Created program'],
        'admin.programs.update' => ['programs', 'Updated program'],
        'admin.programs.destroy' => ['programs', 'Deleted program'],
        'admin.programs.restore' => ['programs', 'Restored program'],
        'admin.sessions.destroy' => ['sessions', 'Signed out every device of'],
        'admin.school-years.semesters.update' => ['settings', 'Updated the semester dates of'],
        'admin.users.store' => ['users', 'Created account'],
        'admin.users.update' => ['users', 'Updated account'],
        'admin.users.destroy' => ['users', 'Deleted account'],
        'admin.users.assign-role' => ['users', 'Changed the role of'],
        'admin.users.active' => ['users', 'Changed the status of'],
        'admin.users.reset-password' => ['users', 'Reset the password of'],
        'admin.users.enrollments.store' => ['users', 'Saved an enrollment for'],
        'admin.users.enrollments.destroy' => ['users', 'Removed an enrollment of'],
        'admin.users.import' => ['imports', 'Uploaded a user import file'],
        'admin.users.import.rows.update' => ['imports', 'Edited an import row'],
        'admin.users.import.commit' => ['imports', 'Started creating imported accounts'],
        'admin.users.import.cancel' => ['imports', 'Cancelled a user import'],
        'admin.users.import.batch.cancel' => ['imports', 'Stopped creating imported accounts'],
        'admin.users.bulk-update.commit' => ['users', 'Bulk updated students\' program and year level'],
        'admin.backups.store' => ['settings', 'Made a backup'],
        'admin.backups.destroy' => ['settings', 'Deleted a backup'],
        'admin.settings.clear-cache' => ['settings', 'Cleared the optimization caches (optimize:clear)'],
        'admin.settings.maintenance' => ['settings', 'Changed maintenance mode'],
        'admin.settings.mail' => ['settings', 'Updated the email (SMTP) settings'],
        'admin.settings.mail.test' => ['settings', 'Sent a test email'],
        'admin.settings.admin-login' => ['settings', 'Changed the key of the administrators\' sign-in page'],
        'profile.photo.update' => ['profile', 'Changed their profile picture'],
        'profile.photo.destroy' => ['profile', 'Removed their profile picture'],
        'admin.account.update' => ['profile', 'Changed their email'],
        'admin.account.password' => ['profile', 'Changed their password'],
        'password.confirm' => ['auth', 'Confirmed their password'],
        'notifications.destroy' => ['notifications', 'Deleted a notification'],
        'notifications.clear' => ['notifications', 'Deleted all their notifications'],
    ];

    /** The request attribute holding a change's extra details (details()), added to its entry by recordRequest. */
    public const DETAILS = 'activity_log_details';

    /**
     * Adds details to the entry of the change being made (recordRequest), e.g. what a delete removed and is gone
     * afterwards. Kept on the application's request: a form request is a copy of it, which the logging never sees.
     */
    public static function details(array $details): void
    {
        $request = app('request');
        $request->attributes->set(self::DETAILS, [...(array) $request->attributes->get(self::DETAILS, []), ...$details]);
    }

    /** Records one entry. Never breaks the request it belongs to. */
    public static function record(?User $user, string $category, string $action, string $description, ?Model $subject = null, array $properties = [], ?Request $request = null): void
    {
        $request ??= request();

        try {
            Entry::create([
                'user_id' => $user?->id,
                'category' => $category,
                'action' => $action,
                'description' => Str::limit($description, 495),
                'subject_type' => $subject ? class_basename($subject) : null,
                'subject_id' => $subject?->getKey(),
                'properties' => $properties ?: null,
                'ip_address' => $request?->ip(),
                'user_agent' => Str::limit((string) $request?->userAgent(), 250, ''),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** A change that went through (LogUserActivity): what it was, on what, and the server's answer. */
    public static function recordRequest(Request $request, ?string $outcome): void
    {
        $name = (string) $request->route()?->getName();
        [$category, $done] = self::ACTIONS[$name] ?? ['other', Str::headline(str_replace(['admin.', '.'], ['', ' '], $name ?: $request->path()))];
        $subject = self::subject($request);

        // the account switch says which way it went
        if ($name === 'admin.users.active') {
            $done = $request->boolean('active') ? 'Activated the account of' : 'Deactivated the account of';
        }

        if ($name === 'admin.activities.store' && $request->filled('series')) {
            $done = 'Added a schedule to activity';
        }

        $label = $subject ? self::label($subject) : self::labelFromInput($request);
        $description = trim($done.($label ? " {$label}" : ''));

        self::record($request->user(), $category, $name ?: $request->method().' '.$request->path(), $description, $subject, array_filter([
            'result' => $outcome,
            ...(array) $request->attributes->get(self::DETAILS, []),
        ]), $request);
    }

    /** The first record in the route (the activity, the account, the program...). */
    private static function subject(Request $request): ?Model
    {
        foreach ($request->route()?->parameters() ?? [] as $value) {
            if ($value instanceof Model) {
                return $value;
            }
        }

        return null;
    }

    private static function label(Model $subject): string
    {
        return match (true) {
            $subject instanceof ActivitySchedule, $subject instanceof Activity => '"'.$subject->title.'"',
            $subject instanceof AttendanceRequest => "{$subject->user?->name} ({$subject->modeLabel()}) at \"{$subject->activity?->title}\"",
            $subject instanceof User => $subject->name,
            $subject instanceof Program => $subject->abbreviation,
            $subject instanceof SchoolYear => 'SY '.$subject->name,
            default => class_basename($subject).' #'.$subject->getKey(),
        };
    }

    /** What a create names: the new activity's title, the new account's or program's name. */
    private static function labelFromInput(Request $request): ?string
    {
        $value = $request->input('title') ?? $request->input('name') ?? $request->input('abbreviation') ?? $request->input('program_name');

        return is_string($value) && $value !== '' ? (str_contains((string) $request->route()?->getName(), 'activities') ? '"'.$value.'"' : $value) : null;
    }
}
