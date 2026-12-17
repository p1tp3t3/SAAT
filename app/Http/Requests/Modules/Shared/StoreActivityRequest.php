<?php

namespace App\Http\Requests\Modules\Shared;

use App\Http\Requests\Concerns\ThrottlesRequest;
use App\Models\Activity;

/**
 * A new activity with its first schedule, or with `series` (the key of an activity) another schedule of that one.
 */
class StoreActivityRequest extends ActivityRequest
{
    use ThrottlesRequest;

    /** At most 10 new activities a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [10, 60];
    }

    /** The activity to add a schedule to (null: a new activity). */
    public function series(): ?Activity
    {
        return $this->filled('series') ? Activity::findByKey($this->input('series')) : null;
    }

    protected function organizerId(): int
    {
        return (int) ($this->series()?->organizer_id ?? parent::organizerId());
    }

    public function authorize(): bool
    {
        return ! $this->filled('series') || (bool) $this->series()?->canBeManagedBy($this->user());
    }

    /** Another schedule has its activity's title. */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($series = $this->series()) {
            $this->merge(['title' => $series->title]);
        }
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'end_date' => ['required', 'date', 'after:start_date'],
            'series' => ['nullable', 'string', function (string $attribute, mixed $value, callable $fail) {
                if ($this->series()?->isArchived()) {
                    $fail('This activity is archived. Restore it to add a schedule.');
                }
            }],
            ...$this->ownProgramsRules(),
        ];
    }
}
