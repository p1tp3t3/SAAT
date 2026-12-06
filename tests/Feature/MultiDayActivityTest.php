<?php

use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Program;
use App\Models\User;
use App\Services\AttendanceAnalyticsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Activities of several days (activity_schedules): each day has its own times, and attendance is taken per day.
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

    $activity = Activity::where('title', 'Sports Fest')->firstOrFail();
    $days = $activity->schedules()->get();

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

    expect($activity->schedules()->count())->toBe(2)
        // a day still in the schedule keeps its QR code (printed copies keep working)
        ->and($activity->schedules()->first()->qr_code)->toBe($codes[0]);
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
        'activity_id' => $activity->id, 'user_id' => $this->participant->id, 'attendance_date' => now()->subDay()->format('Y-m-d'),
        'check_in_time' => now()->subDay(), 'status' => 'present',
    ]);

    $url = route('activities.attendance.scan', $activity);
    $scan = ['source' => 'qr', 'qr_code' => 'training', ...atCampus()];

    // day 2 is a new check-in
    $this->actingAs($this->participant)->post($url, [...$scan, 'face_photo' => UploadedFile::fake()->image('face.jpg'), 'agreed' => '1'], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJson(['success' => true, 'day' => 'Day 2 ('.now()->format('M d').')']);

    expect(Attendance::where('activity_id', $activity->id)->where('user_id', $this->participant->id)->count())->toBe(2)
        ->and(Attendance::where('activity_id', $activity->id)->whereDate('attendance_date', now()->format('Y-m-d'))->exists())->toBeTrue();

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
            'activity_id' => $activity->id, 'user_id' => $this->participant->id, 'attendance_date' => now()->subDays($ago)->format('Y-m-d'),
            'check_in_time' => now()->subDays($ago)->setTime(8, 5), 'status' => 'present',
        ]);
    }

    $stats = app(AttendanceAnalyticsService::class)->participantStats($this->participant->fresh());

    expect($stats['eligible'])->toBe(3)
        ->and($stats['attended'])->toBe(2)
        ->and($stats['missed'])->toBe(1);
    expect(ActivitySchedule::where('activity_id', $activity->id)->count())->toBe(3);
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

    $activity = Activity::where('title', 'Two Venues')->firstOrFail();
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
    $this->travelTo(now()->addDays(4)->setTime(8, 30));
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
        ->and(Activity::query()->status('active')->whereKey($activity->id)->exists())->toBeTrue();

    // a cancelled day takes no attendance
    $this->travelTo(now()->addDay());
    $code = $days[1]->qr_code;
    $this->actingAs($this->participant)->postJson(route('activities.attendance.scan', $activity), ['source' => 'qr', 'qr_code' => $code, 'preflight' => 1, ...atCampus()])
        ->assertStatus(422)->assertJson(['message' => 'Attendance is not currently available for this activity.']);

    // day 1 was held (completed) and day 2 cancelled: the activity is completed
    expect($activity->fresh()->days()[0]->status)->toBe('completed')
        ->and($activity->fresh()->status)->toBe('completed')
        ->and(Activity::query()->status('completed')->whereKey($activity->id)->exists())->toBeTrue();

    // cancelling the whole activity cancels only the days not completed
    $this->actingAs($this->organizer)->postJson(route('admin.activities.cancel', $activity))->assertOk()->assertJson(['status' => 'completed']);
    expect($activity->fresh()->days()->pluck('status')->all())->toBe(['completed', 'cancelled']);
});
