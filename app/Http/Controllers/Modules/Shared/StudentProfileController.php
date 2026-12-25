<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Admin\EnrollmentResource;
use App\Http\Resources\Modules\Admin\SemesterOptionResource;
use App\Http\Resources\Modules\Shared\EnrollmentHistoryResource;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Http\Resources\Modules\Shared\RollingAverageResource;
use App\Http\Resources\Modules\Shared\StudentProfileResource;
use App\Http\Resources\Modules\Shared\UserResource;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use App\Services\AttendanceAnalysisService;
use App\Services\AttendanceAnalyticsService;
use App\Support\AttendanceLog;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A student's profile (read-only), for administrators (every student), activity organizers (the students their
 * activities are open to) and program heads (the students of the programs they head). Tabs: About, Enrollment
 * History, and Attendance Log and Analytics (their attendance numbers and rolling average) for activity organizers and
 * program heads only (administrators see no attendance).
 */
class StudentProfileController extends Controller
{
    public function show(Request $request, User $user, AttendanceAnalyticsService $analytics, AttendanceAnalysisService $analyses): Response
    {
        abort_unless(self::canView($request->user(), $user), 403);

        $user->load(['profile', 'program', 'roles', 'currentEnrollment', 'enrollments.semester.schoolYear', 'enrollments.program', 'enrollments.section']);
        $viewer = $request->user();
        $stats = $analytics->studentStats($user);

        return Inertia::render('Shared/Students/Profile', [
            // About: who they are, and their program and year level in each semester
            'student' => StudentProfileResource::one($user),
            'enrollments' => self::enrollmentHistory($user),
            // Attendance Log: every check-in the student made (Time In / Time Out at an activity), newest first (not for administrators)
            'attendanceLog' => self::seesAnalytics($viewer) ? AttendanceLog::forUser($user) : null,
            // Analytics: activity organizers and program heads only
            'analytics' => self::seesAnalytics($viewer) ? $this->analytics($user, $stats, $analyses, $analytics) : null,
            // administrators add, change and remove the student's enrollments here
            'manageEnrollments' => $viewer->hasRole('Administrator') ? [
                'user' => UserResource::one($user, false),
                'list' => EnrollmentResource::many($user->enrollments),
                'semesters' => SemesterOptionResource::many(Semester::query()->with('schoolYear')->get()->sortByDesc(fn (Semester $semester) => $semester->start_date)),
                'programs' => ProgramResource::many(Program::notArchived()->orderBy('abbreviation')->get()),
                'yearLevels' => collect(Enrollment::YEAR_LEVELS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            ] : null,
        ]);
    }

    /** The Analytics tab: attendance numbers, and the rolling average analysis step by step. */
    private function analytics(User $user, array $stats, AttendanceAnalysisService $analyses, AttendanceAnalyticsService $analytics): array
    {
        $analysis = $analyses->analyzeUser($user->fresh()->load(['program', 'latestEnrollment', 'currentEnrollment', 'attendances.activity']));

        return [
            'stats' => [
                'eligible' => $stats['eligible'],
                'attended' => $stats['attended'],
                'missed' => $stats['missed'],
                'attendance_rate' => $stats['attendance_rate'],
            ],
            // what the numbers count: each day of each activity, attended or missed, and whether its activity counts as attended
            'days' => $analytics->studentDays($user)->map(fn (array $item) => [
                'id' => $item['activity']->id.'|'.$item['day']->slot(),
                // its activity (all of its schedules together, as the cards count them)
                'activity_key' => $item['activity']->activity_id ?: 'schedule-'.$item['activity']->id,
                'activity' => $item['activity']->title,
                'activity_number' => $item['activity']->fullNumber(),
                'date' => Present::date($item['day']->date),
                'date_iso' => $item['day']->starts_at->toIso8601String(),
                'day' => $item['activity']->dayCount() > 1 ? $item['activity']->dayName($item['day']) : null,
                'time_in' => Present::date($item['record']?->check_in_time, 'g:i A'),
                'time_in_iso' => $item['record']?->check_in_time?->toIso8601String(),
                'time_out' => Present::date($item['record']?->check_out_time, 'g:i A'),
                'kiosk' => $item['record']?->kiosk?->kiosk_code,
                'status' => $item['record']?->status ?? 'absent',
                'activity_attended' => $item['activity_attended'],
            ]),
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

    /** A student's program and year level in each semester, newest first (load enrollments.semester and .program). */
    public static function enrollmentHistory(User $user): array
    {
        return EnrollmentHistoryResource::many($user->enrollments->sortByDesc(fn (Enrollment $enrollment) => $enrollment->semester?->start_date));
    }

    /** Whether the viewer may see this student's profile. */
    public static function canView(User $viewer, User $student): bool
    {
        if (! $student->hasRole('Student')) {
            return false;
        }

        return $viewer->hasRole('Administrator')
            || ($viewer->hasRole('Activity Organizer') && self::organizerSees($viewer, $student))
            || ($viewer->hasRole('Program Head') && self::headSees($viewer, $student));
    }

    /** An activity organizer: a student one of their activities is open to. */
    private static function organizerSees(User $organizer, User $student): bool
    {
        return ActivitySchedule::availableTo($student)->organizedBy($organizer->id)->exists();
    }

    /** A program head: a student of a program they head. */
    private static function headSees(User $head, User $student): bool
    {
        return in_array((int) $student->program_id, $head->headedProgramIds(), true);
    }
}
