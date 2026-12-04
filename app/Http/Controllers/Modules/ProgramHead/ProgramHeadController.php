<?php

namespace App\Http\Controllers\Modules\ProgramHead;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\ProgramHead\ActivityAttendanceResource;
use App\Http\Resources\Modules\ProgramHead\RosterResource;
use App\Http\Resources\Modules\Shared\ActivityResource;
use App\Http\Resources\Modules\Shared\PredictionResource;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Http\Resources\Modules\Shared\StudentAttendanceResource;
use App\Models\Activity;
use App\Services\ProgramAttendanceService;
use App\Support\Present;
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
        $predictions = $this->programs->predictions($students);

        return Inertia::render('ProgramHead/Dashboard', [
            ...$scope['props'],
            'summary' => [
                ...$this->programs->summary($activityStats, $students),
            ],
            'trend' => $activityStats->where('ended', true)->take(6)->reverse()->map(fn (array $item) => [
                'key' => $item['activity']->id,
                'label' => $item['activity']->title.' · '.Present::date($item['activity']->start_date),
                'rate' => $item['attendance_rate'],
            ])->values(),
            // each student's prediction: the page counts the high-risk ones
            'predictions' => PredictionResource::many($predictions),
            'needsAttention' => $studentStats
                ->filter(fn (array $item) => $item['attendance_rate'] !== null)
                ->sortBy('attendance_rate')
                ->take(5)
                ->map(fn (array $item) => [
                    'id' => $item['user']->id,
                    'name' => $item['user']->name,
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
        $students = $this->programs->students($scope['ids']);
        $activityStats = $this->programs->activityStats($this->programs->activities($scope['ids']), $students);

        return Inertia::render('ProgramHead/Attendance', [
            ...$scope['props'],
            'activities' => ActivityAttendanceResource::many($activityStats),
        ]);
    }

    /**
     * Live attendance of one activity for the programs' students (the page refreshes while it runs).
     */
    public function activity(Request $request, Activity $activity): Response
    {
        $scope = $this->scope($request);
        abort_unless(Activity::query()->forPrograms($scope['ids'])->whereKey($activity->id)->exists(), 404);

        $students = $this->programs->students($scope['ids']);
        $stats = $this->programs->activityStats(collect([$activity->load('manager')]), $students)->first();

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
        $students = $this->programs->students($scope['ids']);

        return Inertia::render('ProgramHead/Students', [
            ...$scope['props'],
            'students' => StudentAttendanceResource::many($this->programs->studentStatsWithPredictions($students, $this->programs->activities($scope['ids']))),
        ]);
    }

    /**
     * Analytics of the programs: attendance per activity over time, by year level and by program,
     * the predicted risk of the students, and the students with the lowest attendance.
     */
    public function analytics(Request $request): Response
    {
        $scope = $this->scope($request);

        $analytics = $this->programs->analytics($this->programs->students($scope['ids']), $this->programs->activities($scope['ids']));

        return Inertia::render('ProgramHead/Analytics', [
            ...$scope['props'],
            ...$analytics,
            'predictions' => PredictionResource::many($analytics['predictions']),
        ]);
    }

    /**
     * The programs a page covers: all the head holds, or the one picked with ?program=<id> (only one of theirs).
     * Returns ['ids' => [...], 'props' => ['programs' => [...], 'selectedProgram' => ?id]].
     */
    private function scope(Request $request): array
    {
        $held = $request->user()->headedPrograms;
        abort_if($held->isEmpty(), 403, 'Your account has no programs yet. Ask an administrator to assign them.');

        $picked = $request->integer('program');
        $selected = $picked && $held->contains('id', $picked) ? $picked : null;

        return [
            'ids' => $selected ? [$selected] : $held->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'props' => [
                'programs' => ProgramResource::many($held),
                'selectedProgram' => $selected,
            ],
        ];
    }
}
