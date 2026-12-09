<?php

namespace App\Http\Controllers\Modules\ActivityOrganizer;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Http\Resources\Modules\Shared\RollingAverageResource;
use App\Http\Resources\Modules\Shared\StudentAttendanceResource;
use App\Models\ActivitySchedule;
use App\Models\Program;
use App\Models\User;
use App\Services\ProgramAttendanceService;
use App\Support\TermFilter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Activity Organizer pages over the activities they manage and every participant those activities are open to:
 * the participants list and the analytics overview. All programs, or one with ?program=<id>.
 */
class ActivityOrganizerController extends Controller
{
    public function __construct(private ProgramAttendanceService $attendance) {}

    /** The participants of the organizer's activities, with attendance at them and their rolling average. */
    public function participants(Request $request): Response
    {
        $scope = $this->scope($request);

        return Inertia::render('ActivityOrganizer/Participants', [
            ...$scope['props'],
            'participants' => StudentAttendanceResource::many($this->attendance->studentStatsWithAnalysis($scope['students'], $scope['activities'])),
        ]);
    }

    /** Attendance analytics of the organizer's activities. */
    public function analytics(Request $request): Response
    {
        $scope = $this->scope($request);

        $analytics = $this->attendance->analytics($scope['students'], $scope['activities']);

        return Inertia::render('ActivityOrganizer/Analytics', [
            ...$scope['props'],
            ...$analytics,
            'analyses' => RollingAverageResource::many($analytics['analyses']),
        ]);
    }

    /**
     * The organizer's activities (without those cancelled, or archived before they were held), the participants at least one of them is open to
     * (narrowed to ?program=<id>), and the page props for the program picker.
     */
    private function scope(Request $request): array
    {
        $organizer = $request->user();
        abort_unless($organizer->hasRole('Activity Organizer'), 403);

        $term = TermFilter::fromRequest($request);
        $activities = $term->activities(ActivitySchedule::query())
            ->organizedBy($organizer->id)
            ->status(['pending', 'active', 'completed'])
            ->with(['organizer', 'activityDays'])
            ->orderByStart('desc')
            ->get()
            ->filter(fn (ActivitySchedule $activity) => $this->attendance->isHeld($activity))
            ->values();

        $students = $term->filterStudents($this->attendance->students(null))
            ->filter(fn (User $student) => $activities->contains(fn (ActivitySchedule $activity) => $activity->isEligibleFor($student)))
            ->values();

        $programs = Program::query()->whereIn('id', $students->pluck('program_id')->filter()->unique())->orderBy('abbreviation')->get();
        $picked = $request->integer('program');
        $selected = $picked && $programs->contains('id', $picked) ? $picked : null;
        $yearLevel = ProgramAttendanceService::pickedYearLevel($request);

        return [
            // a period: only the days in it count
            'activities' => $term->countIn($activities),
            'students' => $this->attendance->inYearLevel($selected ? $students->where('program_id', $selected)->values() : $students, $yearLevel, $term),
            'props' => [
                'programs' => ProgramResource::many($programs),
                'selectedProgram' => $selected,
                'selectedYearLevel' => $yearLevel,
                ...$term->props(),
                'activityCount' => ActivitySchedule::countActivities($activities),
            ],
        ];
    }
}
