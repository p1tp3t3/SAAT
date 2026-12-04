<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Attendance;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use App\Models\UserProgram;
use Illuminate\Support\Collection;

class AttendanceAnalyticsService
{
    public function scopedAttendances(?int $managerId = null): Collection
    {
        return Attendance::query()
            ->with(['user.program', 'user.userProgram', 'user.roles', 'activity.manager', 'activity.schedules'])
            ->when($managerId !== null, fn ($query) => $query->whereHas('activity', fn ($activity) => $activity->where('manager_id', $managerId)))
            ->get();
    }

    public function globalSummary(?int $managerId = null, ?string $from = null, ?string $to = null): array
    {
        $activities = Activity::query()
            ->with('schedules')
            ->when($managerId !== null, fn ($query) => $query->where('manager_id', $managerId))
            ->get();
        // only days that have taken place are expected (upcoming / running / cancelled ones are not yet);
        // an activity of several days expects its students on each day
        $held = $activities->filter(fn (Activity $activity) => $this->heldDays($activity) > 0);
        $expectedCounts = $this->expectedCounts($held);
        $attendances = $this->eligibleAttendances($this->scopedAttendances($managerId))
            ->filter(fn (Attendance $item) => $item->countsAsAttendedDay())
            ->when($from, fn (Collection $items) => $items->filter(fn (Attendance $item) => $item->check_in_time?->toDateString() >= $from))
            ->when($to, fn (Collection $items) => $items->filter(fn (Attendance $item) => $item->check_in_time?->toDateString() <= $to));

        $attended = $attendances->where('status', 'present')->count();
        $expected = $held->sum(fn (Activity $activity) => ($expectedCounts[$activity->id] ?? 0) * $this->heldDays($activity));
        $absent = max(0, $expected - $attended);

        return [
            'total_activities' => $activities->count(),
            'total_participants' => $expected,
            'total_attendance' => $attended,
            'present' => $attended,
            'absent' => $absent,
            'attendance_rate' => $expected ? min(100, round($attended / $expected * 100, 2)) : null,
            'absence_rate' => $expected ? round($absent / $expected * 100, 2) : null,
            'average_distance' => $attendances->whereNotNull('distance_from_event')->avg('distance_from_event'),
            'average_accuracy' => $attendances->whereNotNull('accuracy')->avg('accuracy'),
            'geofence_verified' => $attendances->where('verification_method', 'geofence')->count(),
        ];
    }

    public function activityPerformance(?int $managerId = null): Collection
    {
        $activities = Activity::query()
            ->with(['manager', 'schedules'])
            ->when($managerId !== null, fn ($query) => $query->where('manager_id', $managerId))
            ->orderByStart('desc')
            ->get();
        $expectedCounts = $this->expectedCounts($activities);
        $attendances = $this->eligibleAttendances($this->scopedAttendances($managerId))->groupBy('activity_id');

        return $activities->map(function (Activity $activity) use ($attendances, $expectedCounts) {
            $days = $this->heldDays($activity);
            $records = $attendances->get($activity->id, collect())->filter(fn (Attendance $item) => $item->countsAsAttendedDay());
            $attended = $records->where('status', 'present')->count();
            // each student is expected on each day that has taken place
            $expected = ($expectedCounts[$activity->id] ?? 0) * max(1, $days);
            $held = $days > 0;

            return [
                'activity' => $activity,
                'expected' => $expected,
                'present' => $attended,
                // nobody is absent from (and there is no rate for) an activity that has not taken place yet
                'absent' => $held ? max(0, $expected - $attended) : 0,
                'attendance_rate' => $held && $expected ? round($attended / $expected * 100, 2) : null,
            ];
        });
    }

    public function expectedCountForActivity(Activity $activity): int
    {
        return $this->expectedCounts(collect([$activity]))[$activity->id] ?? 0;
    }

    private function expectedCounts(Collection $activities): array
    {
        if ($activities->isEmpty()) {
            return [];
        }

        // Participants per program (participants without a program are counted separately).
        $participantCountsByProgram = UserProgram::query()
            ->selectRaw('program_id, COUNT(*) AS participant_count')
            ->whereHas('user', fn ($user) => $user->withRole('Participant'))
            ->groupBy('program_id')
            ->pluck('participant_count', 'program_id');

        $unassignedParticipantCount = User::query()
            ->withRole('Participant')
            ->whereDoesntHave('userProgram')
            ->count();

        return $activities->mapWithKeys(function (Activity $activity) use ($participantCountsByProgram, $unassignedParticipantCount) {
            $isSpecific = ($activity->program_scope ?? 'all') === 'specific';
            $targetProgramIds = $isSpecific
                ? $activity->programIds()
                : $participantCountsByProgram->keys()->all();

            $levels = $activity->yearLevels();
            if ($levels !== []) {
                // limited to year levels: participants (of its programs) in those year levels this semester
                return [$activity->id => User::query()->withRole('Participant')
                    ->when($isSpecific, fn ($users) => $users->inPrograms($targetProgramIds))
                    ->whereHas('enrollments', fn ($enrollment) => $enrollment->whereIn('year_level', $levels)->where('semester_id', Semester::current()?->id))
                    ->count()];
            }

            $expected = collect($targetProgramIds)->sum(fn ($programId) => (int) $participantCountsByProgram->get($programId, 0));

            // an activity for all programs also expects participants without a program
            if (! $isSpecific) {
                $expected += $unassignedParticipantCount;
            }

            return [$activity->id => (int) $expected];
        })->all();
    }

    public function programPerformance(?int $managerId = null): Collection
    {
        $programs = Program::query()
            ->with(['users.roles', 'users.userProgram', 'users.attendances'])
            ->orderBy('abbreviation')
            ->get();
        $activities = Activity::query()
            ->with('schedules')
            ->when($managerId !== null, fn ($query) => $query->where('manager_id', $managerId))
            ->get()
            ->filter(fn (Activity $activity) => $this->heldDays($activity) > 0);

        return $programs->map(function (Program $program) use ($activities) {
            $participants = $program->users->filter(fn (User $user) => $user->hasRole('Participant'));
            $eligible = 0;
            $attended = 0;

            foreach ($participants as $user) {
                $userActivities = $activities->filter(fn (Activity $activity) => $activity->isEligibleFor($user));
                $userActivityIds = $userActivities->pluck('id');
                // each day that has taken place is one expected attendance
                $eligible += $userActivities->sum(fn (Activity $activity) => $this->heldDays($activity));
                $attendedRecords = $user->attendances
                    ->whereIn('activity_id', $userActivityIds)
                    ->where('status', 'present')
                    ->filter(fn (Attendance $item) => $this->isHeldDay($activities->firstWhere('id', $item->activity_id), $item));
                $attended += $attendedRecords->count();
            }

            return [
                'program' => $program,
                'participants' => $participants->count(),
                'activities' => $eligible,
                'expected' => $eligible,
                'attended' => $attended,
                'absent' => max(0, $eligible - $attended),
                'attendance_rate' => $eligible ? round($attended / $eligible * 100, 2) : null,
            ];
        });
    }

    public function participantStats(User $user): array
    {
        $isParticipant = $user->hasRole('Participant');

        $eligibleActivities = $isParticipant
            ? Activity::query()->with('schedules')->availableTo($user)->get()
            : collect();

        $attendances = $isParticipant
            ? $user->attendances()
                ->with('activity')
                ->get()
                ->filter(fn (Attendance $item) => $item->activity && $item->activity->isEligibleFor($user))
            : collect();

        // every day (of an activity open to them) that has ended is one expected attendance
        $eligibleActivities = $eligibleActivities->filter(fn (Activity $activity) => $this->heldDays($activity) > 0);
        $eligible = $eligibleActivities->sum(fn (Activity $activity) => $this->heldDays($activity));
        $attended = $attendances->where('status', 'present')
            ->filter(fn (Attendance $item) => $this->isHeldDay($eligibleActivities->firstWhere('id', $item->activity_id), $item))
            ->unique(fn (Attendance $item) => $item->activity_id.'|'.$item->dayDate())
            ->count();

        return [
            'user' => $user,
            'eligible' => $eligible,
            'attended' => $attended,
            'missed' => max(0, $eligible - $attended),
            'attendance_rate' => $eligible ? round($attended / $eligible * 100, 2) : null,
            'history' => $attendances->sortByDesc('check_in_time')->values(),
        ];
    }

    public function trend(?int $managerId = null, int $periods = 6): Collection
    {
        $attendances = $this->eligibleAttendances($this->scopedAttendances($managerId));

        return $attendances->groupBy(fn (Attendance $attendance) => $attendance->check_in_time?->format('Y-m-d'))
            ->sortKeys()
            ->take(-$periods)
            ->map(fn (Collection $items, string $date) => [
                'date' => $date,
                'attendance_rate' => round($items->count() ? $items->where('status', 'present')->count() / $items->count() * 100 : 0, 2),
                'attendance' => $items->count(),
            ])->values();
    }

    /** Days of the activity that have ended (0 for a cancelled one): each expected its participants. */
    private function heldDays(?Activity $activity): int
    {
        return $activity && $activity->status !== 'cancelled' ? $activity->endedDays()->count() : 0;
    }

    /** The record is for a day of this activity that has ended. */
    private function isHeldDay(?Activity $activity, Attendance $attendance): bool
    {
        return $activity !== null
            && $activity->status !== 'cancelled'
            && in_array($attendance->dayDate(), $activity->endedDays()->map->dateString()->all(), true);
    }

    /** The activity has ended and was not cancelled: its participants were expected to attend. */
    private function hasTakenPlace(?Activity $activity): bool
    {
        return $activity !== null
            && $activity->status !== 'cancelled'
            && ($activity->end_date ?? $activity->start_date)?->lte(now());
    }

    private function eligibleAttendances(Collection $attendances): Collection
    {
        return $attendances->filter(fn (Attendance $attendance) => $attendance->user
            && $attendance->user->hasRole('Participant')
            && $attendance->activity
            && $attendance->activity->isEligibleFor($attendance->user));
    }
}
