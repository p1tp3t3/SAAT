<?php

namespace App\Http\Controllers\Modules\ProgramHead;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\ProgramHead\ActivityAttendanceResource;
use App\Http\Resources\Modules\ProgramHead\RosterResource;
use App\Http\Resources\Modules\Shared\ActivityResource;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Http\Resources\Modules\Shared\RollingAverageResource;
use App\Http\Resources\Modules\Shared\StudentAttendanceResource;
use App\Models\ActivitySchedule;
use App\Services\ProgramAttendanceService;
use App\Support\Present;
use App\Support\TermFilter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Program Head pages: read-only attendance monitoring and analytics for the students of the programs they hold.
 * Every page covers all of the head's programs, or one of them with ?program=<id>.
 */
class ProgramHeadController extends Controller
{
    public function __construct(private ProgramAttendanceService $programs) {}

    /**
     * Program dashboard (shown at /dashboard, see DashboardController).
     */
    public function dashboard(Request $request): Response
    {
        $scope = $this->scope($request);
        $students = $this->programs->students($scope['ids']);
        $activities = $this->programs->activities($scope['ids']);
        $activityStats = $this->programs->activityStats($activities, $students);
        $studentStats = $this->programs->studentStats($students, $activities);
        $analyses = $this->programs->analyses($students);

        return Inertia::render('ProgramHead/Dashboard', [
            ...$scope['props'],
            'summary' => [
                ...$this->programs->summary($activityStats, $students),
            ],
            'trend' => $activityStats->where('held', true)->take(6)->reverse()->map(fn (array $item) => [
                'key' => $item['activity']->id,
                'label' => $item['activity']->title.' · '.Present::date($item['activity']->start_date),
                'rate' => $item['attendance_rate'],
            ])->values(),
            // each student's rolling average analysis: the page counts those below the threshold
            'analyses' => RollingAverageResource::many($analyses),
            'needsAttention' => $studentStats
                ->filter(fn (array $item) => $item['attendance_rate'] !== null)
                ->sortBy('attendance_rate')
                ->take(5)
                ->map(fn (array $item) => [
                    'id' => $item['user']->id,
                    'name' => $item['user']->name,
                    'id_number' => $item['user']->id_number,
                    'program' => $item['user']->program?->abbreviation,
                    'attendance_rate' => $item['attendance_rate'],
                    'missed' => $item['missed'],
                ])->values(),
            'activities' => ActivityAttendanceResource::many($activityStats->take(8)),
        ]);
    }

    /**
     * Every activity open to the programs, with how their students attended it.
     */
    public function attendance(Request $request): Response
    {
        $scope = $this->scope($request);
        $students = $this->programs->inSection($this->programs->inYearLevel($scope['term']->filterStudents($this->programs->students($scope['ids'])), $scope['yearLevel'], $scope['term']), $scope['section'], $scope['term']);
        $activityStats = $this->programs->activityStats($scope['term']->filterActivities($this->programs->activities($scope['ids'])), $students);

        return Inertia::render('ProgramHead/Attendance', [
            ...$scope['props'],
            'activities' => ActivityAttendanceResource::many($activityStats),
        ]);
    }

    /**
     * Live attendance of one activity for the programs' students (the page refreshes while it runs).
     */
    public function activity(Request $request, ActivitySchedule $activity): Response
    {
        $scope = $this->scope($request);
        abort_unless(ActivitySchedule::query()->forPrograms($scope['ids'])->whereKey($activity->id)->exists(), 404);

        $students = $this->programs->students($scope['ids']);
        $stats = $this->programs->activityStats(collect([$activity->load('organizer')]), $students, live: true)->first();

        return Inertia::render('ProgramHead/Activity', [
            ...$scope['props'],
            'activity' => ActivityResource::one($activity),
            'stats' => ActivityAttendanceResource::one($stats),
            'roster' => RosterResource::many($this->programs->roster($activity, $students)),
        ]);
    }

    /**
     * The programs' students with their attendance numbers.
     */
    public function students(Request $request): Response
    {
        $scope = $this->scope($request);
        $students = $this->programs->inSection($this->programs->inYearLevel($scope['term']->filterStudents($this->programs->students($scope['ids'])), $scope['yearLevel'], $scope['term']), $scope['section'], $scope['term']);

        return Inertia::render('ProgramHead/Students', [
            ...$scope['props'],
            'students' => StudentAttendanceResource::many($this->programs->studentStatsWithAnalysis($students, $scope['term']->filterActivities($this->programs->activities($scope['ids'])))),
        ]);
    }

    /**
     * Analytics of the programs: attendance per activity over time, by year level and by program,
     * the rolling average analysis of the students, and the students with the lowest attendance.
     */
    public function analytics(Request $request): Response
    {
        $scope = $this->scope($request);

        // the period picked (a school year / semester, or a date range): its activities and the students enrolled in it
        $term = $scope['term'];
        $analytics = $this->programs->analytics(
            $term->filterStudents($this->programs->students($scope['ids'])),
            $term->filterActivities($this->programs->activities($scope['ids'])),
        );

        return Inertia::render('ProgramHead/Analytics', [
            ...$scope['props'],
            ...$analytics,
            'analyses' => RollingAverageResource::many($analytics['analyses']),
        ]);
    }

    /**
     * The programs a page covers: all the head holds, or the one picked with ?program=<id> (only one of theirs), and
     * the year level picked with ?year_level=1-4 (the list pages narrow their students to it).
     * Returns ['ids' => [...], 'yearLevel' => ?int, 'props' => ['programs' => [...], 'selectedProgram' => ?id, 'selectedYearLevel' => ?int]].
     */
    private function scope(Request $request): array
    {
        $held = $request->user()->headedPrograms;
        abort_if($held->isEmpty(), 403, 'Your account has no programs yet. Ask an administrator to assign them.');

        $picked = $request->integer('program');
        $selected = $picked && $held->contains('id', $picked) ? $picked : null;

        $yearLevel = ProgramAttendanceService::pickedYearLevel($request);
        $term = TermFilter::fromRequest($request);
        // the program shown (the one picked, or their only one): its sections, when divided into sections
        $sections = ProgramAttendanceService::sectionFilter($request, $selected ?? ($held->count() === 1 ? (int) $held->first()->id : null), $yearLevel);

        return [
            'ids' => $selected ? [$selected] : $held->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'yearLevel' => $yearLevel,
            'section' => $sections['selected'],
            'term' => $term,
            'props' => [
                'programs' => ProgramResource::many($held),
                'selectedProgram' => $selected,
                'selectedYearLevel' => $yearLevel,
                'sections' => $sections['options'],
                'selectedSection' => $sections['selected'],
                ...$term->props(),
            ],
        ];
    }
}
