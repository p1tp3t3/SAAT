<?php

namespace App\Http\Controllers\Modules\Shared\Report;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Modules\Shared\StudentProfileController;
use App\Http\Resources\Modules\Shared\Report\ReportExportResource;
use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\AttendanceAnalysisService;
use App\Services\AttendanceAnalyticsService;
use App\Support\ReportExports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One record's report as a PDF (activity organizers and program heads), made in the queue from its page's Generate Report:
 * - a student (the Analytics tab of their profile): their attendance and the rolling average analysis
 * - an activity (its page): what and when, attendance overall, by day and by program, and every check-in.
 *   A program head's report covers the students of the programs they head.
 * The PDF is opened from reports.exports.file once the job is done.
 */
class RecordReportController extends Controller
{
    /** A student's report: made in the queue (GenerateReportJob calls buildStudent). */
    public function student(Request $request, User $user): JsonResponse
    {
        $viewer = $request->user();
        abort_unless(StudentProfileController::seesAnalytics($viewer) && StudentProfileController::canView($viewer, $user), 403);

        return $this->start($viewer, 'student', ['student' => $user->id], $user->name.' - Student Report');
    }

    /**
     * The queries of a student's report (GenerateReportJob): [view, data, file name].
     *
     * @return array{0: string, 1: array, 2: string}
     */
    public function buildStudent(User $viewer, User $user, ?callable $progress = null): array
    {
        $progress ??= fn (int $percent) => null;
        $analytics = app(AttendanceAnalyticsService::class);
        $analyses = app(AttendanceAnalysisService::class);
        $user->load(['program', 'currentEnrollment.section']);
        $progress(30);
        $stats = $analytics->studentStats($user);
        $progress(50);
        $analysis = $analyses->analyzeUser($user->fresh()->load(['program', 'latestEnrollment', 'currentEnrollment', 'attendances.activity']));
        $progress(80);

        return ['reports.student', [
            'student' => [
                'name' => $user->name,
                'id_number' => $user->id_number,
                'program' => $user->program ? $user->program->program_name.' ('.$user->program->abbreviation.')' : null,
                'year_level' => Enrollment::levelLabel($user->currentEnrollment),
            ],
            'stats' => $stats,
            'analysis' => $analysis,
        ], 'student_analytics_'.($user->id_number ?: $user->id)];
    }

    /** An activity's report: made in the queue (GenerateReportJob calls buildActivity). */
    public function activity(Request $request, ActivitySchedule $activity): JsonResponse
    {
        $viewer = $request->user();
        $headOnly = $viewer->hasRole('Program Head') && ! $viewer->hasRole('Activity Organizer');
        abort_unless(
            $viewer->hasRole('Activity Organizer') || ($headOnly && ActivitySchedule::query()->forPrograms($viewer->headedProgramIds())->whereKey($activity->id)->exists()),
            403,
        );

        return $this->start($viewer, 'activity', ['activity' => $activity->id], $activity->title.' - Activity Report');
    }

    /**
     * The queries of an activity's report (GenerateReportJob): [view, data, file name]. A program head's covers the students
     * of the programs they head.
     *
     * @return array{0: string, 1: array, 2: string}
     */
    public function buildActivity(User $viewer, ActivitySchedule $activity, ?callable $progress = null): array
    {
        $progress ??= fn (int $percent) => null;
        $headOnly = $viewer->hasRole('Program Head') && ! $viewer->hasRole('Activity Organizer');
        $activity->load(['activityDays', 'organizer', 'programs']);
        $progress(20);

        // the students it is open to (a program head: of their programs) and their check-ins
        $students = User::query()->withRole('Student')
            ->when($headOnly, fn ($query) => $query->inPrograms($viewer->headedProgramIds()))
            ->with(['program', 'latestEnrollment', 'currentEnrollment.section', 'enrollments', 'roles'])
            ->get()
            ->filter(fn (User $student) => $activity->isEligibleFor($student))
            ->values();
        $progress(45);
        $attendances = Attendance::with('user.program', Attendance::KIOSK)
            ->forActivity($activity)
            ->whereIn('user_id', $students->pluck('id'))
            ->latestTimeIn('asc')
            ->get();
        // (those of the days they are a student of)
        $byId = $students->keyBy('id');
        $attendances = $attendances->filter(fn (Attendance $item) => $activity->expects($byId[$item->user_id], $item->slot()))->values()
            // (where their photos are)
            ->each->setRelation('activity', $activity);

        $days = $activity->days()->values();
        $held = $activity->endedDays();
        $rate = fn (int $attended, int $expected) => $expected ? round(min(100, $attended / $expected * 100), 1).'%' : '—';

        // the totals: the check-ins of the days that have ended, as the expected (before any has: the check-ins so far)
        $slots = $held->map->slot()->all();
        $counted = $held->isEmpty() ? $attendances : $attendances->filter(fn (Attendance $item) => in_array($item->slot(), $slots, true))->values();

        $byDay = $days->map(function (ActivityDay $day) use ($activity, $students, $attendances, $held, $rate) {
            $ended = $held->contains(fn ($item) => $item->id === $day->id);
            $records = $attendances->filter(fn (Attendance $item) => $item->slot() === $day->slot());
            $attended = $records->whereIn('status', Attendance::ATTENDED)->count();
            $expected = $ended ? $students->filter(fn (User $student) => $activity->isEligibleOn($student, $day))->count() : 0;

            return [
                'label' => $activity->dayName($day),
                'date' => $day->date->format('D, M d, Y'),
                'time' => $day->starts_at->format('g:i A').' - '.$day->ends_at->format('g:i A'),
                'location' => $day->location,
                'audience' => $activity->audienceLabel($day),
                'status' => ActivityDay::statusLabel($day->status),
                'expected' => $ended ? $expected : '—',
                'attended' => $attended,
                'late' => $records->where('status', 'late')->count(),
                'rate' => $ended ? $rate($attended, $expected) : 'Not held yet',
            ];
        });

        $byProgram = $students->groupBy(fn (User $student) => $student->program?->abbreviation ?? 'No program')
            ->map(function ($group, $program) use ($activity, $counted, $rate) {
                $attended = $counted->whereIn('user_id', $group->pluck('id'))->whereIn('status', Attendance::ATTENDED)->count();
                $expected = $group->sum(fn (User $student) => $activity->endedDaysFor($student)->count());

                return ['program' => $program, 'students' => $group->count(), 'expected' => $expected, 'attended' => $attended, 'rate' => $rate($attended, $expected)];
            })
            ->sortKeys()
            ->values();

        // each section of a program divided into sections ("BSN 2-A"): its students (none when no student has a section)
        $sectionOf = fn (User $student) => Enrollment::sectionGroup($student->currentEnrollment, $student->program?->abbreviation);
        $bySection = $students->filter($sectionOf)->groupBy($sectionOf)
            ->map(function ($group, $section) use ($activity, $counted, $rate) {
                $attended = $counted->whereIn('user_id', $group->pluck('id'))->whereIn('status', Attendance::ATTENDED)->count();
                $expected = $group->sum(fn (User $student) => $activity->endedDaysFor($student)->count());

                return ['section' => $section, 'students' => $group->count(), 'expected' => $expected, 'attended' => $attended, 'rate' => $rate($attended, $expected)];
            })
            ->sortKeys(SORT_NATURAL)
            ->values();

        $expected = $students->sum(fn (User $student) => $activity->endedDaysFor($student)->count());
        $attended = $counted->whereIn('status', Attendance::ATTENDED)->count();

        $progress(80);

        return ['reports.activity', [
            'activity' => $activity,
            // with students per day, they are in the table of the days
            'separateAudiences' => $days->count() > 1 && $activity->hasSeparateAudiences(),
            'audience' => $days->count() > 1 && $activity->hasSeparateAudiences() ? 'Different students each '.(count($activity->dayDates()) > 1 ? 'day' : 'time slot').' (see By Day)' : $activity->audienceLabel(),
            'scope' => $headOnly ? 'Students of '.$viewer->headedPrograms()->pluck('abbreviation')->implode(', ') : 'Every student it is open to',
            'totals' => [
                'students' => $students->count(),
                'expected' => $expected,
                'attended' => $attended,
                'late' => $counted->where('status', 'late')->count(),
                'missed' => max(0, $expected - $attended),
                'rate' => $rate($attended, $expected),
            ],
            'byDay' => $byDay,
            'byProgram' => $byProgram,
            'bySection' => $bySection,
            // each student's section, for the check-ins ("BSN 2-A")
            'sections' => $students->mapWithKeys(fn (User $student) => [$student->id => $sectionOf($student)])->filter()->all(),
            'attendances' => $attendances,
            'days' => $days,
            'dateCount' => count($activity->dayDates()),
        ], 'activity_report_'.$activity->id];
    }

    /** Queues the report (GenerateReportJob); the page follows its progress (reports.exports.show). */
    private function start(User $viewer, string $kind, array $params, string $title): JsonResponse
    {
        $export = ReportExports::start($viewer, $kind, $params, $title);

        return response()->json(['export' => ReportExportResource::one(ReportExports::get($export['id']))], 202);
    }
}
