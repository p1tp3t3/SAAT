<?php

namespace App\Http\Requests\Modules\Shared;

use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Program;
use App\Support\AudienceConflicts;
use App\Support\Sections;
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
     * A date can have several time slots (e.g. BSIT in the morning, BEED in the afternoon): an entry each, with the same
     * date, its number in schedule[i][session] (1 when left out) and its own times, place and students.
     *
     * Where each day is held: one place for every day (location, latitude, longitude, geofence_radius,
     * venue_photo, remove_venue_photo), or with separate_locations, a place per day (schedule[i][location], ...).
     * Check-in is always verified against the day's map pin, so every day needs one.
     *
     * Who it is for: the same students every day (program_scope, program_ids, year_levels, section_ids), or with
     * separate_audiences, students per day (schedule[i][program_scope], ...): the activity then has none of its own.
     * section_ids narrow a program and year level divided into sections to some of them (App\Support\Sections); those
     * that are not of its programs and year levels are left out (sharedSectionIds, dayAudience).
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
            ...($this->separateAudiences() ? ['program_scope' => 'all', 'program_ids' => [], 'year_levels' => [], 'section_ids' => []] : []),
        ]);
    }

    /** The submitted days, ordered by date and start time (each with its position in the form, _index, for its uploaded photo). */
    private function scheduleInput(): array
    {
        $days = $this->input('schedule');
        if (! is_array($days)) {
            return [];
        }

        return collect($days)
            ->filter(fn ($day) => is_array($day))
            ->map(fn (array $day, $index) => [...$day, '_index' => $index, 'session' => is_numeric($day['session'] ?? null) ? (int) $day['session'] : 1])
            ->sortBy(fn (array $day) => collect(['date', 'start_time'])->map(fn (string $key) => is_string($day[$key] ?? null) ? $day[$key] : '')->implode(' '))
            ->values()
            ->all();
    }

    /** Whose kiosks can be assigned: the activity's organizer. */
    protected function organizerId(): int
    {
        return (int) $this->user()->id;
    }

    /** Each day has its own place (else one place for every day). */
    public function separateLocations(): bool
    {
        return $this->boolean('separate_locations');
    }

    /** Each day has its own students (else the same ones every day). */
    public function separateAudiences(): bool
    {
        return $this->boolean('separate_audiences') && $this->scheduleInput() !== [];
    }

    /** The sections of the students every day, kept to its programs and year levels (Sections::keep). */
    public function sharedSectionIds(): array
    {
        $ids = fn (string $key) => array_map('intval', (array) ($this->input($key) ?? []));

        return Sections::keep($ids('section_ids'), $this->input('program_scope') === 'specific' ? 'specific' : 'all', $ids('program_ids'), $ids('year_levels'));
    }

    /** A day's own students from the form: [program_scope, program_ids, year_levels, section_ids] (nothing when they are the same every day). */
    private function dayAudience(array $day): array
    {
        if (! $this->separateAudiences()) {
            return [];
        }

        $ids = fn (string $key) => collect(is_array($day[$key] ?? null) ? $day[$key] : [])->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        $scope = ($day['program_scope'] ?? null) === 'specific' ? 'specific' : 'all';

        $programIds = $scope === 'specific' ? $ids('program_ids') : [];

        return [
            'program_scope' => $scope,
            'program_ids' => $programIds,
            'year_levels' => $ids('year_levels'),
            'section_ids' => Sections::keep($ids('section_ids'), $scope, $programIds, $ids('year_levels')),
        ];
    }

    /**
     * The days to save: [date, session, starts_at, ends_at, registration_minutes], the day's own students (dayAudience) and its place (location,
     * latitude, longitude, geofence_radius), with its venue photo as venue_photo_upload / remove_venue_photo and shared_place (the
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
                'session' => $day['session'],
                'starts_at' => $day['date'].' '.$day['start_time'].':00',
                'ends_at' => $day['date'].' '.$day['end_time'].':00',
                'registration_minutes' => isset($day['registration_minutes']) ? (int) $day['registration_minutes'] : null,
                ...$this->dayAudience($day),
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
            // the kiosks that take the attendance there (none: all of the organizer's)
            ...(array_key_exists('kiosk_ids', $input) ? ['kiosk_ids' => array_values(array_unique(array_map('intval', (array) $input['kiosk_ids'])))] : []),
            'venue_photo_upload' => $upload instanceof UploadedFile ? $upload : null,
            'remove_venue_photo' => $remove,
        ];
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            // the schedule's own title in its activity (the form always sends it)
            'schedule_title' => ['sometimes', 'required', 'string', 'max:255'],
            // one or more days (a date can have several time slots), each with its own start and end time; after()
            // checks the number of dates and their time slots
            'schedule' => ['nullable', 'array', 'min:1', 'max:'.(self::MAX_DAYS * ActivityDay::MAX_SESSIONS)],
            'schedule.*.date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'schedule.*.session' => ['nullable', 'integer', 'between:1,255'],
            'schedule.*.start_time' => ['required', 'date_format:H:i'],
            'schedule.*.end_time' => ['required', 'date_format:H:i'],
            // registration (Time In) opens this many minutes before its start (left out: as it was, or 30)
            'schedule.*.registration_minutes' => ['nullable', 'integer', Rule::in(ActivityDay::REGISTRATION_MINUTES)],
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
            // the kiosks that take the attendance (none: all of the organizer's), with the place
            'kiosk_ids' => ['nullable', 'array'],
            'kiosk_ids.*' => ['integer', $ownKiosk = Rule::exists('kiosks', 'id')->where('organizer_id', $this->organizerId())],
            'schedule.*.kiosk_ids' => ['nullable', 'array'],
            'schedule.*.kiosk_ids.*' => ['integer', $ownKiosk],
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
            // and, for a program divided into sections, to some of them (none = all of its students)
            'section_ids' => ['nullable', 'array'],
            'section_ids.*' => ['integer', 'exists:program_sections,id'],
            // or (separate_audiences) students per day
            'separate_audiences' => ['nullable', 'boolean'],
            ...($this->separateAudiences() ? [
                'schedule.*.program_scope' => ['required', 'in:all,specific'],
                'schedule.*.program_ids' => ['nullable', 'array', 'required_if:schedule.*.program_scope,specific'],
                'schedule.*.program_ids.*' => ['integer', 'exists:program,id'],
                'schedule.*.year_levels' => ['nullable', 'array'],
                'schedule.*.year_levels.*' => ['integer', 'between:1,4'],
                'schedule.*.section_ids' => ['nullable', 'array'],
                'schedule.*.section_ids.*' => ['integer', 'exists:program_sections,id'],
            ] : []),
        ];
    }

    /**
     * A program head creates activities for the programs they hold only: specific programs, all of them theirs (on every
     * day, when each day has its own students).
     */
    protected function ownProgramsRules(): array
    {
        $user = $this->user();
        if (! $user?->organizesForOwnProgramsOnly()) {
            return [];
        }

        $of = $this->separateAudiences() ? 'schedule.*.' : '';

        return [
            "{$of}program_scope" => ['required', 'in:specific'],
            "{$of}program_ids" => ['required', 'array', 'min:1'],
            "{$of}program_ids.*" => ['integer', Rule::in($user->headedProgramIds())],
        ];
    }

    public function messages(): array
    {
        return [
            'program_scope.in' => 'Choose the programs you head: a program head cannot open an activity to every program.',
            'program_ids.*.in' => 'You can only open activities to the programs you head.',
            'schedule.*.program_scope.in' => 'Choose the programs you head: a program head cannot open a day to every program.',
            'schedule.*.program_scope.required' => 'Choose who each day is for.',
            'schedule.*.program_ids.*.in' => 'You can only open activities to the programs you head.',
            'schedule.*.program_ids.required' => 'Please select at least one program for every day.',
            'schedule.*.program_ids.required_if' => 'Please select at least one program for every day.',
            'start_date.after_or_equal' => 'The activity cannot start in the past.',
            'schedule.max' => 'An activity can run for at most '.self::MAX_DAYS.' days.',
            'schedule.*.date.after_or_equal' => 'A day of the schedule is in the past.',
            'schedule.*.start_time.required' => 'Set a start time for every day.',
            'schedule.*.registration_minutes.in' => 'Registration opens 15 or 30 minutes before the start.',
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
            'kiosk_ids.*.exists' => 'This kiosk was deleted or is not the organizer\'s. Choose another one.',
            'schedule.*.kiosk_ids.*.exists' => 'This kiosk was deleted or is not the organizer\'s. Choose another one.',
            'geofence_radius.min' => 'The geofence radius must be at least :min meters.',
            'geofence_radius.max' => 'The geofence radius may not be more than :max meters.',
        ];
    }

    public function attributes(): array
    {
        return [
            'schedule_title' => 'schedule title',
            'start_date' => 'start time',
            'end_date' => 'end time',
            'geofence_radius' => 'geofence radius',
            'program_ids' => 'programs',
            'program_ids.*' => 'program',
            'year_levels' => 'year levels',
            'year_levels.*' => 'year level',
            'section_ids.*' => 'section',
            'schedule.*.section_ids.*' => 'section',
            'schedule.*.program_ids.*' => 'program',
            'schedule.*.year_levels.*' => 'year level',
        ];
    }

    /**
     * Each day ends after it starts, and the time slots of a date do not clash (checkSessions). On a day, an activity may only be for the year levels of its programs that no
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
                $dates = collect($days)->pluck('date')->unique()->values();

                if ($dates->count() > self::MAX_DAYS) {
                    $validator->errors()->add('schedule', 'An activity can run for at most '.self::MAX_DAYS.' days.');

                    return;
                }

                foreach ($days as $day) {
                    $label = count($days) > 1 ? 'Day '.($dates->search($day['date']) + 1).' ('.Carbon::parse($day['date'])->format('M d').')' : null;

                    if ($day['ends_at'] <= $day['starts_at']) {
                        $validator->errors()->add($this->filled('schedule') ? 'schedule' : 'end_date', ($label ?? 'The activity').': the end time must be after the start time.');
                    }
                }
            },
            function (Validator $validator): void {
                if (! $validator->errors()->hasAny(['start_date', 'end_date', 'schedule', 'schedule.*', 'program_ids', 'program_ids.*', 'year_levels', 'year_levels.*'])) {
                    $this->checkSessions($validator);
                }
            },
            // checked last: a day with a wrong time is reported first
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['start_date', 'end_date', 'schedule', 'schedule.*', 'program_ids', 'program_ids.*', 'year_levels', 'year_levels.*'])) {
                    return;
                }

                $current = $this->route('activity');
                // every program, or its own ones
                $find = fn (array $days, array $audience) => AudienceConflicts::find(
                    AudienceConflicts::dates($days)->all(),
                    ($audience['program_scope'] ?? 'all') === 'specific' ? array_map('intval', (array) ($audience['program_ids'] ?? [])) : Program::pluck('id')->map(fn ($id) => (int) $id)->all(),
                    array_map('intval', (array) ($audience['year_levels'] ?? [])),
                    $current instanceof ActivitySchedule ? $current->id : null,
                    Sections::rows($audience['section_ids'] ?? []),
                );
                // with students per day, each day (time slot) is checked for its own
                $days = $this->scheduleDays();
                $found = $this->separateAudiences()
                    ? array_map(fn (array $day) => $find([$day], $day), $days)
                    : [$find($days, [...$this->only(['program_scope', 'program_ids', 'year_levels']), 'section_ids' => $this->sharedSectionIds()])];

                foreach ($found as $conflicts) {
                    foreach ($conflicts as $date => $conflict) {
                        $validator->errors()->add('schedule', AudienceConflicts::message($date, $conflict));
                    }
                }
            },
        ];
    }

    /**
     * The time slots of each date: numbered differently, and two that share a time are not for the same students. A slot
     * students already checked in on cannot be taken out (its records are for it).
     */
    private function checkSessions(Validator $validator): void
    {
        $activity = $this->route('activity');
        $shared = [...$this->only(['program_scope', 'program_ids', 'year_levels']), 'section_ids' => $this->sharedSectionIds()];

        // nor a whole date with check-ins (they would no longer count anywhere)
        $recorded = $activity instanceof ActivitySchedule
            ? ActivityDay::query()->withoutEagerLoads()->where('activity_schedule_id', $activity->id)->has('attendances')->orderBy('date')->get(['date', 'session'])
            : collect();
        $dates = collect($this->scheduleDays())->pluck('date')->all();
        $recorded->map(fn (ActivityDay $day) => $day->dateString())->unique()
            ->reject(fn (string $date) => in_array($date, $dates, true))
            ->each(fn (string $date) => $validator->errors()->add('schedule', Carbon::parse($date)->format('M d').' already has check-ins, so it cannot be removed or moved to another date.'));

        foreach (collect($this->scheduleInput())->groupBy('date') as $date => $slots) {
            $name = Carbon::parse($date)->format('M d');

            if ($slots->count() > ActivityDay::MAX_SESSIONS) {
                $validator->errors()->add('schedule', "{$name} can have at most ".ActivityDay::MAX_SESSIONS.' time slots.');
            }
            if ($slots->pluck('session')->duplicates()->isNotEmpty()) {
                $validator->errors()->add('schedule.'.$slots->last()['_index'].'.date', 'Each date can only be in the schedule once for each of its time slots.');

                continue;
            }

            foreach ($slots->values() as $index => $slot) {
                foreach ($slots->slice($index + 1) as $other) {
                    $overlap = $slot['start_time'] < $other['end_time'] && $other['start_time'] < $slot['end_time'];
                    if ($overlap && $this->shareStudents($this->dayAudience($slot) ?: $shared, $this->dayAudience($other) ?: $shared)) {
                        $validator->errors()->add('schedule', "{$name}: two time slots for the same students share a time. Change their times or their students.");

                        break 2;
                    }
                }
            }

            if ($recorded->filter(fn (ActivityDay $day) => $day->dateString() === $date)->pluck('session')->diff($slots->pluck('session'))->isNotEmpty()) {
                $validator->errors()->add('schedule', "{$name}: a time slot that already has check-ins cannot be removed.");
            }
        }
    }

    /** Some student can be in both audiences (a program and a year level in common, and a section when both have some for it). */
    private function shareStudents(array $one, array $two): bool
    {
        $programs = fn (array $audience) => ($audience['program_scope'] ?? 'all') === 'specific'
            ? array_map('intval', (array) ($audience['program_ids'] ?? []))
            : Program::pluck('id')->map(fn ($id) => (int) $id)->all();
        $groups = fn (array $audience) => [
            'year_levels' => array_map('intval', (array) ($audience['year_levels'] ?? [])),
            'sections' => Sections::rows($audience['section_ids'] ?? []),
        ];

        foreach (array_intersect($programs($one), $programs($two)) as $programId) {
            if (Sections::sharedLevels($programId, $groups($one), $groups($two)) !== []) {
                return true;
            }
        }

        return false;
    }
}
