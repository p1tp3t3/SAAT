<?php

namespace App\Http\Controllers\Modules\Shared\Report;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Modules\Shared\StudentProfileController;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\AttendanceAnalysisService;
use App\Services\AttendanceAnalyticsService;
use App\Support\AttendanceLog;
use App\Support\PdfPhoto;
use App\Support\PdfReport;
use Illuminate\Http\Request;

/**
 * One record's report as a PDF (activity organizers and program heads), opened in a new tab from its page:
 * - a student (the Analytics tab of their profile): who they are, their attendance, the rolling average analysis,
 *   their enrollments and their attendance log
 * - an activity (its page): what and when, attendance overall, by day and by program, and every check-in.
 *   A program head's report covers the students of the programs they head.
 * ?download=1 saves it instead.
 */
class RecordReportController extends Controller
{
    public function student(Request $request, User $user, AttendanceAnalyticsService $analytics, AttendanceAnalysisService $analyses)
    {
        $viewer = $request->user();
        abort_unless(StudentProfileController::seesAnalytics($viewer) && StudentProfileController::canView($viewer, $user), 403);

        $user->load(['profile', 'program', 'currentEnrollment', 'enrollments.semester.schoolYear', 'enrollments.program']);
        $stats = $analytics->participantStats($user);
        $analysis = $analyses->analyzeUser($user->fresh()->load(['program', 'userProgram', 'currentEnrollment', 'attendances.activity']));

        return $this->pdf($request, 'reports.student', 'student_report_'.($user->id_number ?: $user->id), [
            'student' => [
                'name' => $user->name,
                'id_number' => $user->id_number,
                'email' => $user->email,
                'program' => $user->program ? $user->program->program_name.' ('.$user->program->abbreviation.')' : null,
                'year_level' => Enrollment::yearLevelLabel($user->currentEnrollment?->year_level),
                'contact_number' => $user->profile?->contact_number,
            ],
            'stats' => $stats,
            'analysis' => $analysis,
            'enrollments' => StudentProfileController::enrollmentHistory($user),
            'log' => AttendanceLog::forUser($user),
            // each check-in's photos (Time In, Time Out), small, by record id
            'photos' => Attendance::where('user_id', $user->id)->get()->mapWithKeys(fn (Attendance $attendance) => [
                $attendance->id => ['Time In' => PdfPhoto::thumb($attendance), 'Time Out' => PdfPhoto::thumb($attendance, 'out')],
            ])->all(),
        ]);
    }

    public function activity(Request $request, Activity $activity)
    {
        $viewer = $request->user();
        $headOnly = $viewer->hasRole('Program Head') && ! $viewer->hasRole('Activity Organizer');
        abort_unless(
            $viewer->hasRole('Activity Organizer') || ($headOnly && Activity::query()->forPrograms($viewer->headedProgramIds())->whereKey($activity->id)->exists()),
            403,
        );

        $activity->load(['schedules', 'organizer', 'programs']);

        // the students it is open to (a program head: of their programs) and their check-ins
        $students = User::query()->withRole('Participant')
            ->when($headOnly, fn ($query) => $query->inPrograms($viewer->headedProgramIds()))
            ->with(['program', 'userProgram', 'currentEnrollment', 'roles'])
            ->get()
            ->filter(fn (User $student) => $activity->isEligibleFor($student))
            ->values();
        $attendances = Attendance::with('user.program')
            ->where('activity_id', $activity->id)
            ->whereIn('user_id', $students->pluck('id'))
            ->orderBy('check_in_time')
            ->get();
        // (those of the days they are a participant of)
        $byId = $students->keyBy('id');
        $attendances = $attendances->filter(fn (Attendance $item) => $activity->expects($byId[$item->user_id], $item->slot()))->values();

        $days = $activity->days()->values();
        $held = $activity->endedDays();
        $rate = fn (int $attended, int $expected) => $expected ? round(min(100, $attended / $expected * 100), 1).'%' : '—';

        $byDay = $days->map(function (ActivitySchedule $day) use ($activity, $students, $attendances, $held, $rate) {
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
                'status' => ucfirst($day->status),
                'expected' => $ended ? $expected : '—',
                'attended' => $attended,
                'late' => $records->where('status', 'late')->count(),
                'rate' => $ended ? $rate($attended, $expected) : 'Not held yet',
            ];
        });

        $byProgram = $students->groupBy(fn (User $student) => $student->program?->abbreviation ?? 'No program')
            ->map(function ($group, $program) use ($activity, $attendances, $rate) {
                $attended = $attendances->whereIn('user_id', $group->pluck('id'))->whereIn('status', Attendance::ATTENDED)->count();
                $expected = $group->sum(fn (User $student) => $activity->endedDaysFor($student)->count());

                return ['program' => $program, 'students' => $group->count(), 'expected' => $expected, 'attended' => $attended, 'rate' => $rate($attended, $expected)];
            })
            ->sortKeys()
            ->values();

        $expected = $students->sum(fn (User $student) => $activity->endedDaysFor($student)->count());
        $attended = $attendances->whereIn('status', Attendance::ATTENDED)->count();

        return $this->pdf($request, 'reports.activity', 'activity_report_'.$activity->id, [
            'activity' => $activity,
            // with participants per day, they are in the table of the days
            'separateAudiences' => $days->count() > 1 && $activity->hasSeparateAudiences(),
            'audience' => $days->count() > 1 && $activity->hasSeparateAudiences() ? 'Different participants each '.(count($activity->dayDates()) > 1 ? 'day' : 'time slot').' (see By Day)' : $activity->audienceLabel(),
            'scope' => $headOnly ? 'Students of '.$viewer->headedPrograms()->pluck('abbreviation')->implode(', ') : 'Every student it is open to',
            'totals' => [
                'students' => $students->count(),
                'expected' => $expected,
                'attended' => $attended,
                'late' => $attendances->where('status', 'late')->count(),
                'missed' => max(0, $expected - $attended),
                'rate' => $rate($attended, $expected),
            ],
            'byDay' => $byDay,
            'byProgram' => $byProgram,
            'attendances' => $attendances,
            'days' => $days,
            'dateCount' => count($activity->dayDates()),
        ]);
    }

    /** The PDF, shown in the browser (or downloaded with ?download=1). */
    private function pdf(Request $request, string $view, string $name, array $data)
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(300);

        $pdf = PdfReport::make($view, [...$data, 'generatedAt' => now(), 'generatedBy' => $request->user()->name]);
        $file = $name.'_'.now()->format('Y-m-d_H-i-s').'.pdf';

        return $request->boolean('download') ? $pdf->download($file) : $pdf->stream($file);
    }
}
