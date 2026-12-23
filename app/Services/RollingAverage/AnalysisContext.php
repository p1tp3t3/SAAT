<?php

namespace App\Services\RollingAverage;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What travels through the rolling-average analysis (AttendanceAnalysisService::PIPELINE): one student,
 * filled in stage by stage, then turned into the analysis array the pages get.
 */
class AnalysisContext
{
    /** Every ended activity open to the student, one record each: [{ title, date, status, days, attended, score }], oldest first (CollectHistory). */
    public Collection $history;

    /** The last `window` records of the history (what the average uses). */
    public Collection $records;

    public ?float $rollingAverage = null;

    public ?string $trend = null;

    public string $confidence = 'low';

    public int $consecutiveAbsences = 0;

    public string $reason = '';

    /** The attendance alert (FlagBelowThreshold): the threshold, whether it is crossed, and why. */
    public float $threshold = 75.0;

    public bool $belowThreshold = false;

    public ?string $flagReason = null;

    /**
     * @param  Collection  $endedActivities  activities that have ended, cancelled ones left out
     * @param  array{0: Carbon, 1: Carbon}|null  $period  only the days in this period count (a report's period); null: every day
     */
    public function __construct(public User $user, public Collection $endedActivities, public int $window, public ?array $period = null)
    {
        $this->history = collect();
        $this->records = collect();
    }

    public function count(): int
    {
        return $this->records->count();
    }

    /** The window's scores (0-1), oldest first. */
    public function scores(): Collection
    {
        return $this->records->pluck('score')->values();
    }

    public function toArray(): array
    {
        $round = fn (?float $value) => $value === null ? null : round($value, 2);

        return [
            'user' => $this->user,
            'student_name' => $this->user->name,
            'program' => $this->user->program,
            'activities_analyzed' => $this->count(),
            'rolling_window' => $this->window,
            'rolling_attendance' => $round($this->rollingAverage),
            'trend' => $this->trend,
            'confidence' => $this->confidence,
            'consecutive_absences' => $this->consecutiveAbsences,
            'reason' => $this->reason,
            'threshold' => $this->threshold,
            'below_threshold' => $this->belowThreshold,
            'flag_reason' => $this->flagReason,
            // the latest activity the alert is based on (keeps the student's notification steady)
            'last_activity_at' => $this->records->last()['date'] ?? null,
            // the activities the average used, oldest first
            'window' => $this->records->map(fn (array $record) => [
                'title' => $record['title'],
                'date' => $record['date']?->format('M d, Y'),
                'status' => $record['status'],
                'days' => $record['days'],
                'attended' => $record['attended'],
                'score' => $record['score'],
            ])->values()->all(),
        ];
    }
}
