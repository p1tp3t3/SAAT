<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Shared\Report\AnalyticsAttendanceResource;
use App\Http\Resources\Modules\Shared\RollingAverageResource;
use App\Models\Activity;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\AttendanceAnalysisService;
use App\Services\AttendanceAnalyticsService;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A student's profile (read-only), for administrators (every student), activity organizers (the students their
 * activities are open to) and program heads (the students of the programs they head). Tabs: About, Enrollment
 * History, Attendance Log, and Analytics (their attendance numbers and rolling average) for activity organizers and
 * program heads only.
 */
class StudentProfileController extends Controller
{
    public function show(Request $request, User $user, AttendanceAnalyticsService $analytics, AttendanceAnalysisService $analyses): Response
    {
        abort_unless(self::canView($request->user(), $user), 403);

        $user->load(['profile', 'program', 'roles', 'currentEnrollment', 'enrollments.semester.schoolYear', 'enrollments.program']);
        $viewer = $request->user();
        $stats = $analytics->participantStats($user);

        return Inertia::render('Shared/Students/Profile', [
            // About: who they are, and their program and year level in each semester
            'student' => [
                'id' => $user->id,
                'name' => $user->name,
                'first_name' => $user->profile?->first_name,
                'middle_name' => $user->profile?->middle_name,
                'last_name' => $user->profile?->last_name,
                'suffix' => $user->profile?->suffix,
                'email' => $user->email,
                'id_number' => $user->id_number,
                'contact_number' => $user->profile?->contact_number,
                'avatar_url' => $user->avatarUrl(),
                'active' => (bool) $user->activate,
                'program' => $user->program?->abbreviation,
                'program_name' => $user->program?->program_name,
                'year_level' => Enrollment::yearLevelLabel($user->currentEnrollment?->year_level),
                'joined' => Present::date($user->created_at, 'M d, Y'),
            ],
            'enrollments' => $user->enrollments
                ->sortByDesc(fn (Enrollment $enrollment) => $enrollment->semester?->start_date)
                ->map(fn (Enrollment $enrollment) => [
                    'id' => $enrollment->id,
                    'semester' => $enrollment->semester?->label(),
                    'is_current' => (bool) $enrollment->semester?->isCurrent(),
                    'program' => $enrollment->program?->abbreviation,
                    'year_level' => Enrollment::yearLevelLabel($enrollment->year_level),
                    'status' => $enrollment->status,
                ])
                ->values(),
            // Attendance Log: every check-in the student made (Time In / Time Out at an activity), newest first (every viewer)
            'attendanceLog' => $this->attendanceLog($user),
            // Analytics: activity organizers and program heads only
            'analytics' => self::seesAnalytics($viewer) ? $this->analytics($user, $stats, $analyses) : null,
            'accountUrl' => $viewer->hasRole('Administrator') ? route('admin.users.show', $user) : null,
        ]);
    }

    /**
     * The Attendance Log: each check-in (AnalyticsAttendanceResource) with where the phone placed the student
     * (latitude, longitude, accuracy) and that day's venue (its pin, radius and place), for the map.
     */
    private function attendanceLog(User $user): array
    {
        $records = Attendance::with(['activity.schedules', 'user.program'])->where('user_id', $user->id)->latest('check_in_time')->get();

        return $records->map(function (Attendance $attendance) {
            $day = $attendance->activity?->days()->first(fn ($day) => $day->dateString() === $attendance->dayDate());

            return [
                ...(new AnalyticsAttendanceResource($attendance, true))->resolve(request()),
                'check_in_full' => Present::date($attendance->check_in_time, 'M d, Y g:i A') ?? '—',
                'latitude' => $attendance->latitude,
                'longitude' => $attendance->longitude,
                'accuracy' => $attendance->accuracy,
                'venue' => $day ? [
                    'latitude' => $day->latitude,
                    'longitude' => $day->longitude,
                    'geofence_radius' => $day->radius(),
                    'location' => $day->location,
                    'date_display' => $day->date->format('D, M d, Y'),
                ] : null,
            ];
        })->all();
    }

    /** The Analytics tab: attendance numbers, and the rolling average analysis step by step. */
    private function analytics(User $user, array $stats, AttendanceAnalysisService $analyses): array
    {
        $analysis = $analyses->analyzeUser($user->fresh()->load(['program', 'userProgram', 'currentEnrollment', 'attendances.activity']));

        return [
            'stats' => [
                'eligible' => $stats['eligible'],
                'attended' => $stats['attended'],
                'missed' => $stats['missed'],
                'attendance_rate' => $stats['attendance_rate'],
            ],
            'analysis' => RollingAverageResource::one($analysis),
            // the activities the rolling average used, oldest first
            'analysisWindow' => $analysis['window'],
        ];
    }

    /** Activity organizers and program heads see a student's analytics; administrators do not. */
    public static function seesAnalytics(User $viewer): bool
    {
        return $viewer->hasRole(['Activity Organizer', 'Program Head']);
    }

    /** Whether the viewer may see this student's profile. */
    public static function canView(User $viewer, User $student): bool
    {
        if (! $student->hasRole('Participant')) {
            return false;
        }

        return $viewer->hasRole('Administrator')
            || ($viewer->hasRole('Activity Organizer') && self::organizerSees($viewer, $student))
            || ($viewer->hasRole('Program Head') && self::headSees($viewer, $student));
    }

    /** An activity organizer: a student one of their activities is open to. */
    private static function organizerSees(User $organizer, User $student): bool
    {
        return Activity::availableTo($student)->where('organizer_id', $organizer->id)->exists();
    }

    /** A program head: a student of a program they head. */
    private static function headSees(User $head, User $student): bool
    {
        return in_array((int) $student->program_id, $head->headedProgramIds(), true);
    }
}
