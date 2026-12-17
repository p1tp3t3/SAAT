<?php

namespace App\Http\Requests\Modules\Shared;

use App\Http\Requests\Concerns\ThrottlesRequest;
use App\Models\ActivitySchedule;

class UpdateActivityRequest extends ActivityRequest
{
    use ThrottlesRequest;

    /** At most 30 activity edits a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [30, 60];
    }

    /**
     * Administrators can edit any activity; activity organizers and program heads only their own.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $activity = $this->route('activity');

        if (! $user || ! $activity instanceof ActivitySchedule) {
            return false;
        }

        return $user->hasRole('Administrator')
            || ($user->organizesActivities() && (int) $activity->organizer_id === (int) $user->id);
    }

    protected function organizerId(): int
    {
        return (int) $this->route('activity')->organizer_id;
    }

    /** The form leaves the activity's title as it is (it is changed on the activity's page). */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->mergeIfMissing(['title' => $this->route('activity')->title]);
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'end_date' => ['nullable', 'date', 'after:start_date'],
            ...$this->ownProgramsRules(),
        ];
    }
}
