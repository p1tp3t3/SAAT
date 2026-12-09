<?php

use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use App\Services\AttendanceAnalyticsService;
use App\Services\EnrollmentService;
use App\Services\ProgramAttendanceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Activities of several days (activity_days): each day has its own times, and attendance is taken per day.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    $this->organizer = User::where('email', 'organizer@campustrack.test')->first();
    $this->participant = User::where('email', 'participant@campustrack.test')->first();
    $this->program = Program::where('abbreviation', 'BSIT')->firstOrFail();
    $this->participant->setProgram($this->program->id);

    $this->day = fn (int $offset, string $start, string $end) => [
        'date' => now()->addDays($offset)->format('Y-m-d'),
        'start_time' => $start,
        'end_time' => $end,
    ];
});

it('creates an activity of several days, each with its own schedule', function () {
    $this->actingAs($this->organizer)->post(route('admin.activities.store'), [
        'title' => 'Sports Fest',
        ...campusPin(),
        'schedule' => [($this->day)(3, '08:00', '12:00'), ($this->day)(4, '13:00', '17:00'), ($this->day)(5, '09:00', '11:30')],
    ])->assertSessionHasNoErrors();

    $activity = ActivitySchedule::whereRelation('series', 'title', 'Sports Fest')->firstOrFail();
    $days = $activity->activityDays()->get();

    expect($days)->toHaveCount(3)
        ->and($days[1]->starts_at->format('H:i'))->toBe('13:00')
        ->and($days[2]->ends_at->format('H:i'))->toBe('11:30')
        // start / end: the first day's start and the last day's end
        ->and($activity->start_date->format('Y-m-d H:i'))->toBe(now()->addDays(3)->format('Y-m-d').' 08:00')
        ->and($activity->end_date->format('Y-m-d H:i'))->toBe(now()->addDays(5)->format('Y-m-d').' 11:30');

    // the activity page lists the days
    $this->actingAs($this->organizer)->get(route('admin.activities.show', $activity))
        ->assertInertia(fn (Assert $page) => $page->has('activity.schedule', 3)->where('activity.schedule.1.start_time', '13:00'));

    // each day has its own QR code
    $codes = $days->pluck('qr_code');
    expect($codes->filter()->unique())->toHaveCount(3);

    // editing replaces the days
    $this->actingAs($this->organizer)->put(route('admin.activities.update', $activity), [
        'title' => 'Sports Fest',
        'status' => 'pending',
        ...campusPin(),
        'schedule' => [($this->day)(3, '08:00', '12:00'), ($this->day)(4, '08:00', '12:00')],
    ])->assertSessionHasNoErrors();

    expect($activity->activityDays()->count())->toBe(2)
        // a day still in the schedule keeps its QR code (printed copies keep working)
        ->and($activity->activityDays()->first()->qr_code)->toBe($codes[0]);
});

it('checks every day for a valid time, and lets activities share a time', function () {
    // another activity on the second day, 14:00 to 16:00
    $other = makeActivity(['title' => 'Seminar', 'organizer_id' => $this->organizer->id, 'status' => 'pending', 'qr_code' => 'seminar', 'start_date' => now(), 'end_date' => now(), 'year_levels' => [4]]);
    $other->syncSchedule([[
        'date' => now()->addDays(4)->format('Y-m-d'),
        'starts_at' => now()->addDays(4)->format('Y-m-d').' 14:00:00',
        'ends_at' => now()->addDays(4)->format('Y-m-d').' 16:00:00',
    ]]);

    // the same afternoon, for the other year levels
    $this->actingAs($this->organizer)->post(route('admin.activities.store'), [
        'title' => 'Same afternoon',
        'year_levels' => [1, 2, 3],
        ...campusPin(),
        'schedule' => [($this->day)(3, '08:00', '12:00'), ($this->day)(4, '13:00', '17:00')],
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->organizer)->post(route('admin.activities.store'), [
        'title' => 'Backwards',
        ...campusPin(),
        'schedule' => [($this->day)(3, '12:00', '08:00'), ($this->day)(6, '08:00', '09:00')],
    ])->assertSessionHasErrors(['schedule' => 'Day 1 ('.now()->addDays(3)->format('M d').'): the end time must be after the start time.']);

    // every day is checked: the seminar holds the 4th Year on day 4, whatever the time
    $this->actingAs($this->organizer)->post(route('admin.activities.store'), [
        'title' => 'Taken',
        'year_levels' => [4],
        ...campusPin(),
        'schedule' => [($this->day)(5, '08:00', '12:00'), ($this->day)(4, '08:00', '10:00')],
    ])->assertSessionHasErrors(['schedule' => now()->addDays(4)->format('M d').' is already taken by “Seminar” for 4th Year of every program. No year level is open that day: choose another date.']);
});

it('takes attendance on each day of the activity', function () {
    Storage::fake('local');

    // day 1 was yesterday, day 2 is running now
    $activity = makeActivity([
        'title' => 'Training', 'organizer_id' => $this->organizer->id, 'status' => 'active', 'qr_code' => 'training', 'start_date' => now(), 'end_date' => now(),
        'program_scope' => 'specific', 'program_ids' => [$this->program->id],
    ]);
    $activity->syncSchedule([
        ['date' => now()->subDay()->format('Y-m-d'), 'starts_at' => now()->subDay()->subMinutes(10), 'ends_at' => now()->subDay()->addHour()],
        ['date' => now()->format('Y-m-d'), 'starts_at' => now()->subMinutes(10), 'ends_at' => now()->addHour()],
    ]);
    // they attended day 1
    Attendance::create([
        'activity_schedule_id' => $activity->id, 'user_id' => $this->participant->id, 'attendance_date' => now()->subDay()->format('Y-m-d'),
        'check_in_time' => now()->subDay(), 'status' => 'present',
    ]);

    $url = route('activities.attendance.scan', $activity);
    $scan = ['source' => 'qr', 'qr_code' => 'training', ...atCampus()];

    // day 2 is a new check-in
    $this->actingAs($this->participant)->post($url, [...$scan, 'face_photo' => UploadedFile::fake()->image('face.jpg'), 'agreed' => '1'], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJson(['success' => true, 'day' => 'Day 2 ('.now()->format('M d').')']);

    expect(Attendance::where('activity_schedule_id', $activity->id)->where('user_id', $this->participant->id)->count())->toBe(2)
        ->and(Attendance::where('activity_schedule_id', $activity->id)->whereDate('attendance_date', now()->format('Y-m-d'))->exists())->toBeTrue();

    // day 1's QR code does not check anyone in on day 2
    $dayOneCode = $activity->fresh()->days()->first()->qr_code;
    $this->actingAs($this->participant)->postJson($url, [...$scan, 'qr_code' => $dayOneCode, 'preflight' => 1])
        ->assertStatus(422)
        ->assertJson(['message' => 'This QR code is for Day 1 ('.now()->subDay()->format('M d').'). Scan the QR code of Day 2 ('.now()->format('M d').').']);

    // and only once on day 2
    $this->actingAs($this->participant)->postJson($url, [...$scan, 'preflight' => 1])
        ->assertStatus(409)
        ->assertJson(['message' => 'You have already marked your attendance for Day 2 ('.now()->format('M d').').']);
});

it('counts each ended day as an expected attendance', function () {
    $activity = makeActivity([
        'title' => 'Camp', 'organizer_id' => $this->organizer->id, 'status' => 'completed', 'qr_code' => 'camp', 'start_date' => now(), 'end_date' => now(),
        'program_scope' => 'specific', 'program_ids' => [$this->program->id],
    ]);
    $activity->syncSchedule(collect([4, 3, 2])->map(fn (int $ago) => [
        'date' => now()->subDays($ago)->format('Y-m-d'),
        'starts_at' => now()->subDays($ago)->setTime(8, 0),
        'ends_at' => now()->subDays($ago)->setTime(10, 0),
    ])->all());
    // attended 2 of the 3 days
    foreach ([4, 3] as $ago) {
        Attendance::create([
            'activity_schedule_id' => $activity->id, 'user_id' => $this->participant->id, 'attendance_date' => now()->subDays($ago)->format('Y-m-d'),
            'check_in_time' => now()->subDays($ago)->setTime(8, 5), 'status' => 'present',
        ]);
    }

    $stats = app(AttendanceAnalyticsService::class)->participantStats($this->participant->fresh());

    expect($stats['eligible'])->toBe(3)
        ->and($stats['attended'])->toBe(2)
        ->and($stats['missed'])->toBe(1);
    expect(ActivityDay::where('activity_schedule_id', $activity->id)->count())->toBe(3);
});

it('holds each day at its own place and checks in against the pin of that day', function () {
    Storage::fake('local');
    $campus = campusPin();
    $sportsComplex = ['latitude' => 6.9187400, 'longitude' => 122.0760300];

    $this->actingAs($this->organizer)->post(route('admin.activities.store'), [
        'title' => 'Two Venues',
        'separate_locations' => 1,
        'schedule' => [
            [...($this->day)(3, '08:00', '12:00'), 'location' => 'Gymnasium', ...$campus, 'geofence_radius' => 100, 'venue_photo' => UploadedFile::fake()->image('gym.jpg')],
            [...($this->day)(4, '08:00', '12:00'), 'location' => 'Sports Complex', ...$sportsComplex, 'geofence_radius' => 200],
        ],
    ])->assertSessionHasNoErrors();

    $activity = ActivitySchedule::whereRelation('series', 'title', 'Two Venues')->firstOrFail();
    [$first, $second] = $activity->days()->all();
    expect([$first->location, $second->location])->toBe(['Gymnasium', 'Sports Complex'])
        ->and($second->latitude)->toBe(6.91874)
        ->and($second->radius())->toBe(200)
        ->and($first->venue_photo)->not->toBeNull()
        ->and($second->venue_photo)->toBeNull()
        ->and($activity->hasSeveralPlaces())->toBeTrue();

    // every day needs its pin
    $this->actingAs($this->organizer)->post(route('admin.activities.store'), [
        'title' => 'No Pin',
        'separate_locations' => 1,
        'schedule' => [[...($this->day)(3, '08:00', '12:00'), 'location' => 'Somewhere']],
    ])->assertSessionHasErrors(['schedule.0.latitude' => 'Set the location of every day on the map.']);

    // on the second day, check-in is verified against the sports complex, not the campus
    $this->travelTo(now()->addDays(4)->setTime(8, 10));
    $url = route('activities.attendance.scan', $activity);
    $scan = ['source' => 'qr', 'qr_code' => $second->qr_code, 'preflight' => 1, 'accuracy' => 10];

    $this->actingAs($this->participant)->postJson($url, [...$scan, ...$campus])
        ->assertStatus(422)->assertJsonFragment(['message' => 'You are outside the attendance area. Please move closer to the activity location and try again.']);
    $this->actingAs($this->participant)->postJson($url, [...$scan, ...$sportsComplex])->assertOk();
});

it('keeps a status for each day: one day can be cancelled while the others run', function () {
    $activity = makeActivity([
        'title' => 'Seminar Series', 'organizer_id' => $this->organizer->id, 'qr_code' => 'series', 'start_date' => now(), 'end_date' => now(),
    ]);
    $activity->syncSchedule([
        ['date' => now()->format('Y-m-d'), 'starts_at' => now()->subMinutes(10), 'ends_at' => now()->addHour()],
        ['date' => now()->addDay()->format('Y-m-d'), 'starts_at' => now()->addDay()->subMinutes(10), 'ends_at' => now()->addDay()->addHour()],
    ]);

    // opening the page moves each day by its own times: today runs, tomorrow waits
    $this->actingAs($this->organizer)->get(route('admin.activities.show', $activity))
        ->assertInertia(fn (Assert $page) => $page->where('activity.status', 'active')
            ->where('activity.schedule.0.status', 'active')
            ->where('activity.schedule.1.status', 'pending'));

    // cancel only tomorrow
    $this->actingAs($this->organizer)->postJson(route('admin.activities.cancel', $activity), ['day' => now()->addDay()->format('Y-m-d')])
        ->assertOk()
        ->assertJson(['message' => 'Day 2 ('.now()->addDay()->format('M d').') cancelled!', 'status' => 'active']);
    $days = $activity->fresh()->days();
    expect($days[0]->status)->toBe('active')->and($days[1]->status)->toBe('cancelled')
        ->and(ActivitySchedule::query()->status('active')->whereKey($activity->id)->exists())->toBeTrue();

    // a cancelled day takes no attendance
    $this->travelTo(now()->addDay());
    $code = $days[1]->qr_code;
    $this->actingAs($this->participant)->postJson(route('activities.attendance.scan', $activity), ['source' => 'qr', 'qr_code' => $code, 'preflight' => 1, ...atCampus()])
        ->assertStatus(422)->assertJson(['message' => 'Attendance is not currently available for this activity.']);

    // day 1 was held (completed) and day 2 cancelled: the activity is completed
    expect($activity->fresh()->days()[0]->status)->toBe('completed')
        ->and($activity->fresh()->status)->toBe('completed')
        ->and(ActivitySchedule::query()->status('completed')->whereKey($activity->id)->exists())->toBeTrue();

    // cancelling the whole activity cancels only the days not completed
    $this->actingAs($this->organizer)->postJson(route('admin.activities.cancel', $activity))->assertOk()->assertJson(['status' => 'completed']);
    expect($activity->fresh()->days()->pluck('status')->all())->toBe(['completed', 'cancelled']);
});

it('gives each day of an activity its own participants, in their own tables', function () {
    $nursing = Program::where('abbreviation', 'BSN')->firstOrFail();
    $form = fn (array $first, array $second) => [
        'title' => 'Research Week',
        ...campusPin(),
        'separate_audiences' => 1,
        'schedule' => [[...($this->day)(3, '08:00', '12:00'), ...$first], [...($this->day)(4, '08:00', '12:00'), ...$second]],
    ];
    $it = ['program_scope' => 'specific', 'program_ids' => [$this->program->id]];
    $level = ['program_scope' => 'all', 'year_levels' => [4, 3]];

    // a day for specific programs needs one, and each day says who it is for
    $this->actingAs($this->organizer)->post(route('admin.activities.store'), $form($it, ['program_scope' => 'specific']))
        ->assertSessionHasErrors(['schedule.1.program_ids' => 'Please select at least one program for every day.']);
    $this->actingAs($this->organizer)->post(route('admin.activities.store'), $form($it, []))
        ->assertSessionHasErrors('schedule.1.program_scope');

    $this->actingAs($this->organizer)->post(route('admin.activities.store'), $form($it, $level))->assertSessionHasNoErrors();
    $activity = ActivitySchedule::whereRelation('series', 'title', 'Research Week')->firstOrFail();
    [$one, $two] = $activity->days()->all();

    expect($activity->program_scope)->toBe('all')
        ->and($activity->programs)->toHaveCount(0)
        ->and($activity->audienceOf($one))->toBe(['scope' => 'specific', 'program_ids' => [$this->program->id], 'year_levels' => []])
        ->and($activity->audienceOf($two))->toBe(['scope' => 'all', 'program_ids' => [], 'year_levels' => [3, 4]])
        ->and(DB::table('activity_day_program')->where('activity_day_id', $one->id)->count())->toBe(1)
        ->and(DB::table('activity_day_year_level')->where('activity_day_id', $two->id)->count())->toBe(2);

    $this->actingAs($this->organizer)->get(route('admin.activities.show', $activity))
        ->assertInertia(fn (Assert $page) => $page->where('activity.separate_audiences', true)
            ->where('activity.schedule.0.programs.0.abbreviation', 'BSIT')
            ->where('activity.schedule.1.year_levels', [3, 4]));

    // a day is only taken for its own participants: BSN can use day 1, BSIT cannot
    $other = fn (Program $program) => ['title' => 'Other', ...campusPin(), 'program_scope' => 'specific', 'program_ids' => [$program->id], 'schedule' => [($this->day)(3, '08:00', '12:00')]];
    $this->actingAs($this->organizer)->post(route('admin.activities.store'), $other($this->program))->assertSessionHasErrors('schedule');
    $this->actingAs($this->organizer)->post(route('admin.activities.store'), $other($nursing))->assertSessionHasNoErrors();
    // and checked per day: BSN is now taken on day 1
    $this->actingAs($this->organizer)->put(route('admin.activities.update', $activity), $form(['program_scope' => 'specific', 'program_ids' => [$nursing->id]], $level))->assertSessionHasErrors('schedule');

    // a program only used by a day is in use: archived, not deleted
    expect(Program::find($this->program->id)->activitySchedules()->count())->toBe(1);

    // back to the same participants every day
    $this->actingAs($this->organizer)->put(route('admin.activities.update', $activity), [
        'title' => 'Research Week', ...campusPin(), ...$it, 'schedule' => [($this->day)(3, '08:00', '12:00'), ($this->day)(4, '08:00', '12:00')],
    ])->assertSessionHasNoErrors();
    expect($activity->fresh()->hasSeparateAudiences())->toBeFalse()
        ->and($activity->fresh()->programIds())->toBe([$this->program->id])
        ->and(DB::table('activity_day_program')->count() + DB::table('activity_day_year_level')->count())->toBe(0);
});

it('keeps a program head to their own programs on every day', function () {
    $nursing = Program::where('abbreviation', 'BSN')->firstOrFail();
    $head = User::factory()->create(['activate' => true]);
    $head->syncRoles(['Program Head']);
    $head->headedPrograms()->sync([$this->program->id]);
    $form = fn (array $second) => [
        'title' => 'Program Days', ...campusPin(), 'separate_audiences' => 1,
        'schedule' => [
            [...($this->day)(3, '08:00', '12:00'), 'program_scope' => 'specific', 'program_ids' => [$this->program->id], 'year_levels' => [1]],
            [...($this->day)(4, '08:00', '12:00'), ...$second],
        ],
    ];

    $this->actingAs($head)->post(route('admin.activities.store'), $form(['program_scope' => 'all']))->assertSessionHasErrors('schedule.1.program_scope');
    $this->actingAs($head)->post(route('admin.activities.store'), $form(['program_scope' => 'specific', 'program_ids' => [$nursing->id]]))->assertSessionHasErrors('schedule.1.program_ids.0');
    $this->actingAs($head)->post(route('admin.activities.store'), $form(['program_scope' => 'specific', 'program_ids' => [$this->program->id], 'year_levels' => [2]]))->assertSessionHasNoErrors();
});

it('expects and checks in only the participants of each day', function () {
    Storage::fake('local');
    $nursing = Program::where('abbreviation', 'BSN')->firstOrFail();
    $nurse = User::factory()->create(['activate' => true]);
    $nurse->syncRoles(['Participant']);
    $nurse->setProgram($nursing->id);

    // yesterday was for BSN, today is for BSIT
    $activity = makeActivity(['title' => 'Split Days', 'organizer_id' => $this->organizer->id]);
    $activity->syncSchedule([
        ['date' => now()->subDay()->format('Y-m-d'), 'starts_at' => now()->subDay()->startOfDay(), 'ends_at' => now()->subDay()->startOfDay()->addHour(), 'status' => 'completed', 'location' => 'Clinic', 'program_scope' => 'specific', 'program_ids' => [$nursing->id]],
        ['date' => now()->format('Y-m-d'), 'starts_at' => now()->subMinutes(10), 'ends_at' => now()->addHour(), 'status' => 'active', 'qr_code' => 'split', 'location' => 'Laboratory', 'program_scope' => 'specific', 'program_ids' => [$this->program->id]],
    ]);
    $activity = $activity->fresh();
    $nurse = $nurse->fresh();
    $student = $this->participant->fresh();

    expect($activity->endedDaysFor($nurse))->toHaveCount(1)
        ->and($activity->endedDaysFor($student))->toHaveCount(0)
        ->and(ActivitySchedule::availableTo($nurse)->whereKey($activity->id)->exists())->toBeTrue()
        ->and(ActivitySchedule::forPrograms([Program::where('abbreviation', 'BEED')->value('id')])->whereKey($activity->id)->exists())->toBeFalse()
        // for each student the activity is only their days
        ->and($activity->narrowedTo($nurse)->status)->toBe('completed')
        ->and($activity->narrowedTo($student)->status)->toBe('active')
        ->and($activity->narrowedTo($student)->location)->toBe('Laboratory')
        ->and($activity->days())->toHaveCount(2);

    $this->actingAs($student)->get(route('participant.activities.show', $activity))
        ->assertInertia(fn (Assert $page) => $page->has('activity.schedule', 1)->where('activity.schedule.0.day', 2)->where('activity.location', 'Laboratory')->where('activity.separate_audiences', false));

    // one student per day is expected
    $perDay = $activity->days()->map(fn ($day) => app(AttendanceAnalyticsService::class)->expectedOn($activity, collect([$day])))->all();
    expect($perDay)->toBe([User::withRole('Participant')->inPrograms([$nursing->id])->count(), User::withRole('Participant')->inPrograms([$this->program->id])->count()]);

    $scan = ['source' => 'qr', 'qr_code' => 'split', ...atCampus(), 'agreed' => '1'];
    $url = route('activities.attendance.scan', $activity);
    $this->actingAs($nurse)->post($url, [...$scan, 'face_photo' => UploadedFile::fake()->image('face.jpg')], ['Accept' => 'application/json'])
        ->assertForbidden()
        ->assertJson(['message' => 'You are not a participant on Day 2 ('.now()->format('M d').'). It is for: BSIT · every year level.']);
    $this->actingAs($student)->post($url, [...$scan, 'face_photo' => UploadedFile::fake()->image('face.jpg')], ['Accept' => 'application/json'])->assertOk();

    // the analytics: each day out of its own participants, and the report prints
    $this->actingAs($this->organizer)->get(route('admin.activities.analytics', $activity))
        ->assertInertia(fn (Assert $page) => $page->where('summary.expected', array_sum($perDay))->where('days.0.expected', $perDay[0])->where('days.1.attended', 1));
    $this->actingAs($this->organizer)->get(route('reports.activity.pdf', $activity))->assertOk();
});

it('gives a day several time slots, each with its own times and participants', function () {
    $teaching = Program::where('abbreviation', 'BEED')->firstOrFail();
    $slot = fn (int $offset, int $session, string $start, string $end, array $programs = [], array $levels = []) => [
        ...($this->day)($offset, $start, $end), 'session' => $session,
        'program_scope' => $programs ? 'specific' : 'all', 'program_ids' => $programs, 'year_levels' => $levels,
    ];
    $form = fn (array $schedule) => ['title' => 'Half Days', ...campusPin(), 'separate_audiences' => 1, 'schedule' => $schedule];
    // day 1: BSIT in the morning, BEED in the afternoon; day 2: everyone in the morning, BEED 1st Year in the afternoon
    $schedule = [
        $slot(3, 1, '08:00', '12:00', [$this->program->id]),
        $slot(3, 2, '13:00', '17:00', [$teaching->id]),
        $slot(4, 1, '08:00', '12:00'),
        $slot(4, 2, '13:00', '17:00', [$teaching->id], [1]),
    ];

    $this->actingAs($this->organizer)->post(route('admin.activities.store'), $form($schedule))->assertSessionHasNoErrors();
    $activity = ActivitySchedule::whereRelation('series', 'title', 'Half Days')->firstOrFail();
    $first = now()->addDays(3)->format('Y-m-d');

    expect($activity->days())->toHaveCount(4)
        ->and($activity->dayDates())->toHaveCount(2)
        ->and($activity->daySlots()[1])->toBe($first.'-2')
        ->and($activity->days()->map(fn ($day) => $activity->dayName($day))->all())->toBe(['Day 1 Morning', 'Day 1 Afternoon', 'Day 2 Morning', 'Day 2 Afternoon'])
        ->and($activity->audienceLabel($activity->days()[3]))->toBe('BEED · 1st Year')
        ->and($activity->days()->pluck('qr_code')->unique())->toHaveCount(4);

    $this->actingAs($this->organizer)->get(route('admin.activities.show', $activity))
        ->assertInertia(fn (Assert $page) => $page->has('activity.schedule', 4)->where('activity.schedule.1.label', 'Day 1 Afternoon')->where('activity.schedule.1.slot', $first.'-2'));
    // a BSIT student sees the morning of both days, still by their names
    $narrowed = $activity->narrowedTo($this->participant->fresh());
    expect($narrowed->days()->map(fn ($day) => $narrowed->dayName($day))->all())->toBe(['Day 1 Morning', 'Day 2 Morning']);

    // editing keeps each slot's QR code; a third slot makes them sessions
    $codes = $activity->days()->pluck('qr_code', 'id')->values();
    $this->actingAs($this->organizer)->put(route('admin.activities.update', $activity), $form([...$schedule, $slot(3, 3, '17:00', '18:00')]))->assertSessionHasNoErrors();
    $activity = $activity->fresh();
    expect($activity->dayOfSlot($first.'-2')->qr_code)->toBe($codes[1])
        ->and($activity->dayName($activity->dayOfSlot($first.'-3')))->toBe('Day 1 Session 3');

    // two slots at the same time: only for different students; and a slot is in it once
    $store = fn (array $slots) => $this->actingAs($this->organizer)->post(route('admin.activities.store'), [...$form($slots), 'title' => 'Other']);
    $store([$slot(6, 1, '08:00', '12:00', [$this->program->id]), $slot(6, 2, '11:00', '13:00')])->assertSessionHasErrors('schedule');
    $store([$slot(6, 1, '08:00', '12:00'), $slot(6, 1, '13:00', '17:00')])->assertSessionHasErrors('schedule.1.date');
    $store([$slot(6, 1, '08:00', '12:00', [$this->program->id]), $slot(6, 2, '11:00', '13:00', [$teaching->id])])->assertSessionHasNoErrors();
});

it('takes a Time In and a Time Out at each time slot of a day', function () {
    Storage::fake('local');
    $this->travelTo(now()->setTime(8, 5));
    $teaching = Program::where('abbreviation', 'BEED')->firstOrFail();
    $teacher = User::factory()->create(['activate' => true]);
    $teacher->syncRoles(['Participant']);
    $teacher->setProgram($teaching->id);
    $today = now()->format('Y-m-d');

    $activity = makeActivity(['title' => 'Two Times', 'organizer_id' => $this->organizer->id]);
    $activity->syncSchedule([
        ['date' => $today, 'session' => 1, 'starts_at' => "$today 08:00:00", 'ends_at' => "$today 12:00:00", 'qr_code' => 'am', 'program_scope' => 'all'],
        ['date' => $today, 'session' => 2, 'starts_at' => "$today 13:00:00", 'ends_at' => "$today 17:00:00", 'qr_code' => 'pm', 'program_scope' => 'specific', 'program_ids' => [$teaching->id]],
    ]);
    $activity = $activity->fresh();
    $scan = function (User $user, string $code) use ($activity) {
        return $this->actingAs($user->fresh())->post(route('activities.attendance.scan', $activity), [
            'source' => 'qr', 'qr_code' => $code, ...atCampus(), 'agreed' => '1', 'face_photo' => UploadedFile::fake()->image('face.jpg'),
        ], ['Accept' => 'application/json']);
    };

    // 8:05: the morning; the afternoon is not open yet
    $scan($teacher, 'pm')->assertStatus(422)->assertJsonPath('action_message', 'Time In is not yet available. Attendance for Afternoon ('.now()->format('M d').') opens at 12:30 PM.');
    $scan($teacher, 'am')->assertOk()->assertJsonPath('mode', 'time-in');
    $scan($this->participant, 'am')->assertOk();

    // 12:40: the afternoon has opened, and the morning can still Time Out with its own code
    $this->travelTo(now()->setTime(12, 40));
    $scan($teacher, 'am')->assertOk()->assertJsonPath('mode', 'time-out');
    $scan($teacher, 'pm')->assertOk()->assertJsonPath('mode', 'time-in');
    $scan($this->participant, 'pm')->assertForbidden();

    $this->travelTo(now()->setTime(17, 5));
    $scan($teacher, 'pm')->assertOk()->assertJsonPath('mode', 'time-out');

    $records = Attendance::where('activity_schedule_id', $activity->id)->where('user_id', $teacher->id)->orderBy('session')->get();
    expect($records->pluck('session')->all())->toBe([1, 2])
        ->and($records->whereNotNull('check_out_time'))->toHaveCount(2)
        ->and($activity->endedDaysFor($teacher->fresh()))->toHaveCount(2)
        ->and($activity->endedDaysFor($this->participant->fresh()))->toHaveCount(1);

    $stats = app(AttendanceAnalyticsService::class)->participantStats($teacher->fresh());
    expect($stats['attended'])->toBe(2);
    $this->actingAs($this->organizer)->get(route('admin.activities.analytics', $activity))
        ->assertInertia(fn (Assert $page) => $page->where('days.0.label', 'Morning')->where('days.0.attended', 2)->where('days.1.attended', 1));
    $this->actingAs($this->organizer)->get(route('reports.activity.pdf', $activity))->assertOk();
    $this->actingAs($teacher->fresh())->get(route('participant.history'))
        ->assertInertia(fn (Assert $page) => $page->has('history', 2)->where('history.0.day_label', 'Afternoon'));

    // a slot with check-ins stays in the schedule
    $this->travelTo(now()->setTime(17, 6));
    $this->actingAs($this->organizer)->put(route('admin.activities.update', $activity), [
        'title' => 'Two Times', ...campusPin(), 'schedule' => [['date' => $today, 'session' => 1, 'start_time' => '08:00', 'end_time' => '12:00']],
    ])->assertSessionHasErrors('schedule');
});

it('works out every rate from the same days: ended, not cancelled, in the period and program picked', function () {
    $this->travelTo(now()->setTime(12, 0));
    $other = User::factory()->create(['activate' => true]);
    $other->syncRoles(['Participant']);
    $other->setProgram($this->program->id);
    $bsit = User::withRole('Participant')->inProgram($this->program->id)->count();

    // two days held, today's morning slot running, one cancelled day to come
    $activity = makeActivity(['title' => 'Week', 'organizer_id' => $this->organizer->id, 'program_scope' => 'specific', 'program_ids' => [$this->program->id]]);
    $slot = fn (int $offset, int $start, int $end, string $status) => [
        'date' => now()->addDays($offset)->format('Y-m-d'), 'starts_at' => now()->addDays($offset)->setTime($start, 0), 'ends_at' => now()->addDays($offset)->setTime($end, 0), 'status' => $status,
    ];
    $activity->syncSchedule([$slot(-2, 8, 10, 'completed'), $slot(-1, 8, 10, 'completed'), $slot(0, 11, 14, 'active'), $slot(1, 8, 10, 'cancelled')]);
    $checkIn = fn (User $user, int $offset) => Attendance::create([
        'activity_schedule_id' => $activity->id, 'user_id' => $user->id, 'attendance_date' => now()->addDays($offset)->format('Y-m-d'), 'check_in_time' => now()->addDays($offset), 'status' => 'present',
    ]);
    // day 1: both; day 2: one; today (running): one
    $checkIn($this->participant, -2);
    $checkIn($other, -2);
    $checkIn($this->participant, -1);
    $checkIn($other, 0);
    $rate = fn (int $attended, int $expected) => round($attended / $expected * 100, 2);
    $sameRate = fn (int $attended, int $expected) => fn ($value) => abs($value - $rate($attended, $expected)) < 0.001;

    $analytics = app(AttendanceAnalyticsService::class);
    $row = fn (...$args) => $analytics->activityPerformance($this->organizer->id, ...$args)->first(fn (array $item) => $item['activity']->id === $activity->id);

    // the two ended days; then only the first; then for a program it is not for
    expect($row())->toMatchArray(['present' => 3, 'expected' => $bsit * 2, 'attendance_rate' => $rate(3, $bsit * 2)]);
    $first = now()->subDays(2)->format('Y-m-d');
    expect($row($first, $first))->toMatchArray(['present' => 2, 'expected' => $bsit, 'attendance_rate' => $rate(2, $bsit)])
        ->and($row(null, null, Program::where('abbreviation', 'BSN')->value('id')))->toMatchArray(['present' => 0, 'expected' => 0]);

    // the activities report: the students who attended, and the check-ins its rate is of (before the filter below: it is remembered)
    $this->actingAs($this->organizer)->get(route('admin.reports.activities'))
        ->assertInertia(fn (Assert $page) => $page->where('activities', fn ($rows) => array_intersect_key(collect($rows)->firstWhere('title', 'Week'), ['attendances_count' => 0, 'check_ins' => 0]) === ['attendances_count' => 2, 'check_ins' => '3 of '.($bsit * 2).' check-ins']));

    // the attendance report's cards follow its filters, for the expected and the attended alike
    $this->actingAs($this->organizer)->get(route('admin.reports.attendance', ['activity_id' => $activity->id, 'period' => 'dates', 'date_from' => $first, 'date_to' => $first]))
        ->assertInertia(fn (Assert $page) => $page->where('summary.present', 2)->where('summary.total_participants', $bsit)->where('summary.attendance_rate', $sameRate(2, $bsit)));

    // the program service (analytics overview, participants, program heads) counts the days held of a running activity too
    $service = app(ProgramAttendanceService::class);
    $students = $service->students([$this->program->id]);
    $stats = fn (bool $live = false) => $service->activityStats(collect([$activity->fresh()]), $students, $live)->first();
    expect($stats())->toMatchArray(['present' => 3, 'expected' => $bsit * 2, 'ended' => false, 'held' => true, 'attendance_rate' => $rate(3, $bsit * 2)])
        // monitoring it: today's check-ins too
        ->and($stats(true))->toMatchArray(['present' => 4, 'expected' => $bsit * 3]);

    // the roster is of the day now (Time In has closed: absent), with the days attended so far
    $roster = $service->roster($activity->fresh(), $students)->keyBy(fn (array $entry) => $entry['user']->id);
    expect($roster[$this->participant->id])->toMatchArray(['status' => 'absent', 'days_attended' => 2, 'days_opened' => 3])
        ->and($roster[$other->id])->toMatchArray(['status' => 'present', 'days_attended' => 2, 'days_opened' => 3]);

    // a cancelled last day does not keep it from ending
    $this->travelTo(now()->setTime(15, 0));
    expect($stats())->toMatchArray(['present' => 4, 'expected' => $bsit * 3, 'ended' => true]);
});

it('keeps the dates that have check-ins when the schedule is edited', function () {
    $activity = makeActivity(['title' => 'Moved', 'organizer_id' => $this->organizer->id]);
    $activity->syncSchedule(collect([1, 2])->map(fn (int $offset) => [
        'date' => now()->addDays($offset)->format('Y-m-d'), 'starts_at' => now()->addDays($offset)->setTime(8, 0), 'ends_at' => now()->addDays($offset)->setTime(10, 0),
    ])->all());
    Attendance::create(['activity_schedule_id' => $activity->id, 'user_id' => $this->participant->id, 'attendance_date' => now()->addDay()->format('Y-m-d'), 'check_in_time' => now(), 'status' => 'present']);
    $save = fn (array $days) => $this->actingAs($this->organizer)->putJson(route('admin.activities.update', $activity), [
        'title' => 'Moved', 'location' => 'Gym', ...atCampus(), 'program_scope' => 'specific', 'program_ids' => [$this->program->id], 'schedule' => $days,
    ]);

    $save([($this->day)(2, '08:00', '10:00')])->assertUnprocessable()
        ->assertJsonPath('errors.schedule.0', now()->addDay()->format('M d').' already has check-ins, so it cannot be removed or moved to another date.');
    // the other day can go
    $save([($this->day)(1, '08:00', '10:00')])->assertOk();
    expect($activity->fresh()->days())->toHaveCount(1);
});

it('keeps the participants of a past activity when students move up a year, and counts each once in the report', function () {
    $this->travelTo('2026-10-05 12:00');
    $enroll = fn (User $student, int $level) => app(EnrollmentService::class)->enroll($student, Semester::current(), $this->program->id, $level);
    $freshman = User::factory()->participant()->create();
    $enroll($freshman, 1);

    // two days for 1st years, both attended
    $activity = makeActivity(['title' => 'Freshmen Days', 'organizer_id' => $this->organizer->id, 'program_scope' => 'specific', 'program_ids' => [$this->program->id], 'year_levels' => [1]]);
    $activity->syncSchedule(collect([3, 2])->map(fn (int $ago) => [
        'date' => now()->subDays($ago)->format('Y-m-d'), 'starts_at' => now()->subDays($ago)->setTime(8, 0), 'ends_at' => now()->subDays($ago)->setTime(10, 0), 'status' => 'completed',
    ])->all());
    foreach ([3, 2] as $ago) {
        Attendance::create(['activity_schedule_id' => $activity->id, 'user_id' => $freshman->id, 'attendance_date' => now()->subDays($ago)->format('Y-m-d'), 'check_in_time' => now()->subDays($ago)->setTime(8, 0), 'status' => 'present']);
    }
    $row = fn () => collect(app()->make(AttendanceAnalyticsService::class)->activityPerformance($this->organizer->id))->first(fn (array $item) => $item['activity']->id === $activity->id);
    $numbers = fn () => collect($row())->except('activity')->all();
    $before = $numbers();

    expect($before['present'])->toBe(2)
        ->and($before['attended_participants'])->toBe(1)
        ->and($before['expected'])->toBe($before['expected_participants'] * 2);
    $this->actingAs($this->organizer)->get(route('admin.reports.activities'))
        ->assertInertia(fn (Assert $page) => $page->where('activities', function ($rows) use ($before) {
            $shown = collect($rows)->firstWhere('title', 'Freshmen Days');

            return $shown['attendances_count'] === 1 && $shown['expected'] === $before['expected_participants'] && $shown['check_ins'] === "2 of {$before['expected']} check-ins";
        }));

    // the next school year: they are in 2nd year, and there is a new 1st year
    $this->travelTo('2027-10-05 12:00');
    $enroll($freshman, 2);
    $new = User::factory()->participant()->create();
    $enroll($new, 1);
    $freshman = $freshman->fresh();
    $new = $new->fresh();
    $activity = $activity->fresh();

    expect($numbers())->toBe($before)
        ->and($activity->isEligibleFor($freshman))->toBeTrue()
        ->and($activity->isEligibleFor($new))->toBeFalse()
        ->and(ActivitySchedule::availableTo($freshman)->whereKey($activity->id)->exists())->toBeTrue()
        ->and(ActivitySchedule::availableTo($new)->whereKey($activity->id)->exists())->toBeFalse()
        ->and(app(AttendanceAnalyticsService::class)->participantStats($freshman))->toMatchArray(['attended' => 2]);

    // one still to come goes by their year level now
    $next = makeActivity(['title' => 'Next', 'organizer_id' => $this->organizer->id, 'year_levels' => [1]]);
    $next->syncSchedule([['date' => '2028-02-01', 'starts_at' => '2028-02-01 08:00:00', 'ends_at' => '2028-02-01 10:00:00']]);
    $next = $next->fresh();
    expect($next->isEligibleFor($new))->toBeTrue()
        ->and($next->isEligibleFor($freshman))->toBeFalse()
        ->and(ActivitySchedule::availableTo($new)->whereKey($next->id)->exists())->toBeTrue()
        ->and(ActivitySchedule::availableTo($freshman)->whereKey($next->id)->exists())->toBeFalse();
});

it('keeps the results of past activities when students join, change programs or leave', function () {
    $this->travelTo('2026-10-05 12:00');
    $bsn = Program::where('abbreviation', 'BSN')->value('id');
    $enroll = fn (User $student, int $program, string $status = 'enrolled') => app(EnrollmentService::class)->enroll($student, Semester::current(), $program, 1, $status);
    [$shifter, $quiet, $graduate] = User::factory()->participant()->count(3)->create()->all();
    foreach ([$shifter, $quiet, $graduate] as $student) {
        $enroll($student, $this->program->id);
    }

    $held = function (string $title, array $audience = []) {
        $activity = makeActivity(['title' => $title, 'organizer_id' => $this->organizer->id, ...$audience]);
        $activity->syncSchedule([['date' => now()->subDay()->format('Y-m-d'), 'starts_at' => now()->subDay()->setTime(8, 0), 'ends_at' => now()->subDay()->setTime(10, 0), 'status' => 'completed']]);

        return $activity->fresh();
    };
    $everyone = $held('Everyone');
    $bsitOnly = $held('BSIT only', ['program_scope' => 'specific', 'program_ids' => [$this->program->id]]);
    foreach ([$everyone, $bsitOnly] as $activity) {
        Attendance::create(['activity_schedule_id' => $activity->id, 'user_id' => $shifter->id, 'attendance_date' => now()->subDay()->format('Y-m-d'), 'check_in_time' => now()->subDay()->setTime(8, 0), 'status' => 'present']);
    }
    $numbers = fn (ActivitySchedule $activity) => collect(app()->make(AttendanceAnalyticsService::class)->activityPerformance($this->organizer->id)
        ->first(fn (array $item) => $item['activity']->id === $activity->id))->except('activity')->all();
    $before = [$numbers($everyone), $numbers($bsitOnly)];
    expect($before[1]['present'])->toBe(1);

    // the next semester: one changes programs, one graduates, one is not enrolled yet, and a new student joins
    $this->travelTo('2027-03-01 12:00');
    $enroll($shifter, $bsn);
    $enroll($graduate, $this->program->id, 'graduated');
    $new = User::factory()->participant()->create();
    $enroll($new, $this->program->id);
    $second = $held('Second semester');

    // and the school year after it, so the second semester is past too
    $this->travelTo('2027-10-05 12:00');
    $latest = User::factory()->participant()->create();
    $enroll($latest, $this->program->id);
    [$shifter, $quiet, $graduate, $new, $latest] = collect([$shifter, $quiet, $graduate, $new, $latest])->map->fresh()->all();

    expect([$numbers($everyone), $numbers($bsitOnly)])->toBe($before);

    // the same for one student, from the model and from the query
    $attends = function (User $user, ActivitySchedule $activity) {
        $eligible = $activity->fresh()->isEligibleFor($user);
        expect(ActivitySchedule::availableTo($user)->whereKey($activity->id)->exists())->toBe($eligible);

        return $eligible;
    };
    expect($attends($shifter, $bsitOnly))->toBeTrue()
        ->and($attends($new, $everyone))->toBeFalse()
        ->and($attends($new, $bsitOnly))->toBeFalse()
        ->and($attends($new, $second))->toBeTrue()
        ->and($attends($latest, $second))->toBeFalse()
        // without an enrollment in the second semester, they are still a student of their program
        ->and($attends($quiet, $second))->toBeTrue();
    expect(app(AttendanceAnalyticsService::class)->participantStats($latest)['missed'])->toBe(0);

    // one to come is for their program now
    $next = makeActivity(['title' => 'Next', 'organizer_id' => $this->organizer->id, 'program_scope' => 'specific', 'program_ids' => [$bsn]]);
    $next->syncSchedule([['date' => '2027-11-01', 'starts_at' => '2027-11-01 08:00:00', 'ends_at' => '2027-11-01 10:00:00']]);
    expect($attends($shifter, $next))->toBeTrue()->and($attends($new, $next))->toBeFalse();
});
