<?php

namespace App\Services\Prediction;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What travels through the rolling-average pipeline (AttendancePredictionService::PIPELINE): one participant,
 * filled in stage by stage, then turned into the prediction array the pages get.
 */
class PredictionContext
{
    /** Every ended activity open to the participant: [{ title, date, status, score }], oldest first. */
    public Collection $history;

    /** The last `window` records of the history (what the averages use). */
    public Collection $records;

    public ?float $rollingAverage = null;

    public ?float $weightedAverage = null;

    public ?string $trend = null;

    public float $trendAdjustment = 0.0;

    public ?float $prediction = null;

    public ?string $risk = null;

    public string $confidence = 'low';

    public int $consecutiveAbsences = 0;

    public string $reason = '';

    /** The attendance alert (FlagBelowThreshold): the threshold, whether it is crossed, and why. */
    public float $threshold = 75.0;

    public bool $belowThreshold = false;

    public ?string $flagReason = null;

    /**
     * @param  Collection  $endedActivities  activities that have ended, cancelled ones left out
     */
    public function __construct(public User $user, public Collection $endedActivities, public int $window)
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
            'participant_name' => $this->user->name,
            'program' => $this->user->program,
            'activities_analyzed' => $this->count(),
            'rolling_window' => $this->window,
            'rolling_attendance' => $round($this->rollingAverage),
            'weighted_rolling_average' => $round($this->weightedAverage),
            'trend' => $this->trend,
            'trend_adjustment' => $this->trend === null ? null : $this->trendAdjustment,
            'predicted_attendance' => $round($this->prediction),
            'risk' => $this->risk,
            'confidence' => $this->confidence,
            'consecutive_absences' => $this->consecutiveAbsences,
            'reason' => $this->reason,
            'threshold' => $this->threshold,
            'below_threshold' => $this->belowThreshold,
            'flag_reason' => $this->flagReason,
            // the latest activity the alert is based on (keeps the participant's notification steady)
            'last_activity_at' => $this->records->last()['date'] ?? null,
            // the activities the averages used, oldest first
            'window' => $this->records->map(fn (array $record) => [
                'title' => $record['title'],
                'date' => $record['date']?->format('M d, Y'),
                'status' => $record['status'],
                'score' => $record['score'],
            ])->values()->all(),
        ];
    }
}
