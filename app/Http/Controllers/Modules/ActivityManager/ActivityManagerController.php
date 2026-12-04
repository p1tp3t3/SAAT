<?php

namespace App\Http\Controllers\Modules\ActivityManager;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Shared\PredictionResource;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Http\Resources\Modules\Shared\StudentAttendanceResource;
use App\Models\Activity;
use App\Models\Program;
use App\Models\User;
use App\Services\ProgramAttendanceService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Activity Manager pages over the activities they manage and every participant those activities are open to:
 * the participants list and the analytics overview. All programs, or one with ?program=<id>.
 */
class ActivityManagerController extends Controller
{
    public function __construct(private ProgramAttendanceService $attendance) {}

    /** The participants of the manager's activities, with attendance at them and the predicted risk. */
    public function participants(Request $request): Response
    {
        $scope = $this->scope($request);

        return Inertia::render('ActivityManager/Participants', [
            ...$scope['props'],
            'participants' => StudentAttendanceResource::many($this->attendance->studentStatsWithPredictions($scope['students'], $scope['activities'])),
        ]);
    }

    /** Attendance analytics of the manager's activities. */
    public function analytics(Request $request): Response
    {
        $scope = $this->scope($request);

        $analytics = $this->attendance->analytics($scope['students'], $scope['activities']);

        return Inertia::render('ActivityManager/Analytics', [
            ...$scope['props'],
            ...$analytics,
            'predictions' => PredictionResource::many($analytics['predictions']),
        ]);
    }

    /**
     * The manager's activities (cancelled ones left out), the participants at least one of them is open to
     * (narrowed to ?program=<id>), and the page props for the program picker.
     */
    private function scope(Request $request): array
    {
        $manager = $request->user();
        abort_unless($manager->hasRole('Activity Manager'), 403);

        $activities = Activity::query()
            ->where('manager_id', $manager->id)
            ->status(['pending', 'active', 'completed'])
            ->with('manager')
            ->orderByStart('desc')
            ->get();

        $students = $this->attendance->students(null)
            ->filter(fn (User $student) => $activities->contains(fn (Activity $activity) => $activity->isEligibleFor($student)))
            ->values();

        $programs = Program::query()->whereIn('id', $students->pluck('program_id')->filter()->unique())->orderBy('abbreviation')->get();
        $picked = $request->integer('program');
        $selected = $picked && $programs->contains('id', $picked) ? $picked : null;

        return [
            'activities' => $activities,
            'students' => $selected ? $students->where('program_id', $selected)->values() : $students,
            'props' => [
                'programs' => ProgramResource::many($programs),
                'selectedProgram' => $selected,
                'activityCount' => $activities->count(),
            ],
        ];
    }
}
