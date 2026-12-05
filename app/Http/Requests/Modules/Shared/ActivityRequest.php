<?php

namespace App\Http\Requests\Modules\Shared;

use App\Models\Activity;
use App\Models\Program;
use App\Support\AudienceConflicts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Rules shared by creating and updating an activity.
 */
abstract class ActivityRequest extends FormRequest
{
    /** Geofence radius bounds, in metres (same as the map picker). */
    public const MIN_RADIUS = 10;

    public const MAX_RADIUS = 5000;

    /** An activity runs on at most this many days. */
    public const MAX_DAYS = 31;

    /**
     * The schedule comes as days: schedule[i][date], [start_time], [end_time] (one day or several, each with its
     * own times). start_date / end_date are then the first day's start and the last day's end, so the rules
     * below check them as before (they are not saved: the days are).
     *
     * Where each day is held: one place for every day (location, latitude, longitude, geofence_radius,
     * venue_photo, remove_venue_photo), or with separate_locations, a place per day (schedule[i][location], ...).
     * Check-in is always verified against the day's map pin, so every day needs one.
     */
    protected function prepareForValidation(): void
    {
        $days = $this->scheduleInput();
        if ($days === []) {
            return;
        }

        $first = $days[0];
        $last = $days[count($days) - 1];
        $this->merge([
            'start_date' => ($first['date'] ?? '').'T'.($first['start_time'] ?? ''),
            'end_date' => ($last['date'] ?? '').'T'.($last['end_time'] ?? ''),
        ]);
    }

    /** The submitted days, ordered by date (each with its position in the form, _index, for its uploaded photo). */
    private function scheduleInput(): array
    {
        $days = $this->input('schedule');
        if (! is_array($days)) {
            return [];
        }

        return collect($days)
            ->filter(fn ($day) => is_array($day))
            ->map(fn (array $day, $index) => [...$day, '_index' => $index])
            ->sortBy(fn (array $day) => (string) ($day['date'] ?? ''))
            ->values()
            ->all();
    }

    /** Each day has its own place (else one place for every day). */
    public function separateLocations(): bool
    {
        return $this->boolean('separate_locations');
    }

    /**
     * The days to save: [date, starts_at, ends_at] and the day's place (location, latitude, longitude,
     * geofence_radius), with its venue photo as venue_photo_upload / remove_venue_photo and shared_place (the
     * place is the one for every day). Without a schedule, one day from start_date to end_date.
     *
     * @return array<int, array<string, mixed>>
     */
    public function scheduleDays(): array
    {
        $shared = [...$this->place($this->all(), $this->file('venue_photo'), $this->boolean('remove_venue_photo')), 'shared_place' => true];
        $days = $this->scheduleInput();

        if ($days !== []) {
            return array_map(fn (array $day) => [
                'date' => $day['date'],
                'starts_at' => $day['date'].' '.$day['start_time'].':00',
                'ends_at' => $day['date'].' '.$day['end_time'].':00',
                ...($this->separateLocations()
                    ? [...$this->place($day, $this->file("schedule.{$day['_index']}.venue_photo"), filter_var($day['remove_venue_photo'] ?? false, FILTER_VALIDATE_BOOLEAN)), 'shared_place' => false]
                    : $shared),
            ], $days);
        }

        if (! $this->filled('start_date')) {
            return [];
        }

        $start = Carbon::parse($this->input('start_date'));
        $end = $this->filled('end_date') ? Carbon::parse($this->input('end_date')) : $start->copy();

        return [['date' => $start->format('Y-m-d'), 'starts_at' => $start->format('Y-m-d H:i:s'), 'ends_at' => $end->format('Y-m-d H:i:s'), ...$shared]];
    }

    /** A place from the form's values (the shared ones, or a day's). */
    private function place(array $input, mixed $upload, bool $remove): array
    {
        $number = fn (string $key) => is_numeric($input[$key] ?? null) ? (float) $input[$key] : null;

        return [
            'location' => filled($input['location'] ?? null) ? trim((string) $input['location']) : null,
            'latitude' => $number('latitude'),
            'longitude' => $number('longitude'),
            'geofence_radius' => $number('geofence_radius') !== null ? (int) round($number('geofence_radius')) : null,
            'venue_photo_upload' => $upload instanceof UploadedFile ? $upload : null,
            'remove_venue_photo' => $remove,
        ];
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            // one or more days, each with its own start and end time
            'schedule' => ['nullable', 'array', 'min:1', 'max:'.self::MAX_DAYS],
            'schedule.*.date' => ['required', 'date_format:Y-m-d', 'distinct', 'after_or_equal:today'],
            'schedule.*.start_time' => ['required', 'date_format:H:i'],
            'schedule.*.end_time' => ['required', 'date_format:H:i'],
            'description' => ['nullable', 'string'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            // where it is held: one place for every day, or (separate_locations) a place per day
            'separate_locations' => ['nullable', 'boolean'],
            'location' => ['nullable', 'string', 'max:255'],
            'latitude' => [Rule::requiredIf(fn () => ! $this->separateLocations()), 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => [Rule::requiredIf(fn () => ! $this->separateLocations()), 'nullable', 'numeric', 'between:-180,180'],
            'geofence_radius' => ['nullable', 'integer', 'min:'.self::MIN_RADIUS, 'max:'.self::MAX_RADIUS],
            'schedule.*.location' => ['nullable', 'string', 'max:255'],
            'schedule.*.latitude' => [Rule::requiredIf(fn () => $this->separateLocations()), 'nullable', 'numeric', 'between:-90,90'],
            'schedule.*.longitude' => [Rule::requiredIf(fn () => $this->separateLocations()), 'nullable', 'numeric', 'between:-180,180'],
            'schedule.*.geofence_radius' => ['nullable', 'integer', 'min:'.self::MIN_RADIUS, 'max:'.self::MAX_RADIUS],
            'schedule.*.venue_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'schedule.*.remove_venue_photo' => ['nullable', 'boolean'],
            // poster and venue photo (optional images, up to 5 MB); remove_* clears the saved one
            'poster' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'venue_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_poster' => ['nullable', 'boolean'],
            'remove_venue_photo' => ['nullable', 'boolean'],
            'program_scope' => ['nullable', 'in:all,specific'],
            'program_ids' => ['nullable', 'array', 'required_if:program_scope,specific'],
            'program_ids.*' => ['integer', 'exists:program,id'],
            // all or specific programs can be limited to year levels (none = every year level)
            'year_levels' => ['nullable', 'array'],
            'year_levels.*' => ['integer', 'distinct', 'between:1,4'],
        ];
    }

    /**
     * A program head creates activities for the programs they hold only: specific programs, all of them theirs.
     */
    protected function ownProgramsRules(): array
    {
        $user = $this->user();
        if (! $user?->organizesForOwnProgramsOnly()) {
            return [];
        }

        return [
            'program_scope' => ['required', 'in:specific'],
            'program_ids' => ['required', 'array', 'min:1'],
            'program_ids.*' => ['integer', 'distinct', Rule::in($user->headedProgramIds())],
        ];
    }

    public function messages(): array
    {
        return [
            'program_scope.in' => 'Choose the programs you head: a program head cannot open an activity to every program.',
            'program_ids.*.in' => 'You can only open activities to the programs you head.',
            'start_date.after_or_equal' => 'The activity cannot start in the past.',
            'schedule.max' => 'An activity can run for at most :max days.',
            'schedule.*.date.after_or_equal' => 'A day of the schedule is in the past.',
            'schedule.*.date.distinct' => 'Each date can only be in the schedule once.',
            'schedule.*.start_time.required' => 'Set a start time for every day.',
            'schedule.*.end_time.required' => 'Set an end time for every day.',
            'end_date.after' => 'The end time must be after the start time.',
            'program_ids.required_if' => 'Please select at least one program.',
            'poster.image' => 'The poster must be an image.',
            'poster.mimes' => 'Upload the poster as JPG, PNG or WebP.',
            'poster.max' => 'The poster may not be larger than 5 MB.',
            'venue_photo.image' => 'The venue photo must be an image.',
            'venue_photo.mimes' => 'Upload the venue photo as JPG, PNG or WebP.',
            'venue_photo.max' => 'The venue photo may not be larger than 5 MB.',
            'latitude.required' => 'Set the activity location on the map.',
            'longitude.required' => 'Set the activity location on the map.',
            'schedule.*.latitude.required' => 'Set the location of every day on the map.',
            'schedule.*.longitude.required' => 'Set the location of every day on the map.',
            'schedule.*.geofence_radius.min' => 'The geofence radius must be at least :min meters.',
            'schedule.*.geofence_radius.max' => 'The geofence radius may not be more than :max meters.',
            'schedule.*.venue_photo.image' => 'The venue photo must be an image.',
            'schedule.*.venue_photo.mimes' => 'Upload the venue photo as JPG, PNG or WebP.',
            'schedule.*.venue_photo.max' => 'The venue photo may not be larger than 5 MB.',
            'geofence_radius.min' => 'The geofence radius must be at least :min meters.',
            'geofence_radius.max' => 'The geofence radius may not be more than :max meters.',
        ];
    }

    public function attributes(): array
    {
        return [
            'start_date' => 'start time',
            'end_date' => 'end time',
            'geofence_radius' => 'geofence radius',
            'program_ids' => 'programs',
            'program_ids.*' => 'program',
            'year_levels' => 'year levels',
            'year_levels.*' => 'year level',
        ];
    }

    /**
     * Each day ends after it starts. On a day, an activity may only be for the year levels of its programs that no
     * other activity covers that day (AudienceConflicts): whoever schedules first holds them, for everyone (activity
     * organizers, program heads and administrators alike).
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['start_date', 'end_date', 'schedule', 'schedule.*']) || ! $this->filled('start_date')) {
                    return;
                }
                if (! $this->filled('schedule') && ! $this->filled('end_date')) {
                    return;
                }

                $days = $this->scheduleDays();

                foreach ($days as $index => $day) {
                    $label = count($days) > 1 ? 'Day '.($index + 1).' ('.Carbon::parse($day['date'])->format('M d').')' : null;

                    if ($day['ends_at'] <= $day['starts_at']) {
                        $validator->errors()->add($this->filled('schedule') ? 'schedule' : 'end_date', ($label ?? 'The activity').': the end time must be after the start time.');
                    }
                }
            },
            // checked last: a day with a wrong time is reported first
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['start_date', 'end_date', 'schedule', 'schedule.*', 'program_ids', 'program_ids.*', 'year_levels', 'year_levels.*'])) {
                    return;
                }

                $current = $this->route('activity');
                $conflicts = AudienceConflicts::find(
                    AudienceConflicts::dates($this->scheduleDays())->all(),
                    // every program, or its own ones
                    $this->input('program_scope', 'all') === 'specific' ? array_map('intval', (array) $this->input('program_ids', [])) : Program::pluck('id')->map(fn ($id) => (int) $id)->all(),
                    array_map('intval', (array) $this->input('year_levels', [])),
                    $current instanceof Activity ? $current->id : null,
                );

                foreach ($conflicts as $date => $conflict) {
                    $validator->errors()->add('schedule', AudienceConflicts::message($date, $conflict));
                }
            },
        ];
    }
}
