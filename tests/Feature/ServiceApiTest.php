<?php

use App\Models\ActivitySchedule;
use App\Models\Program;
use App\Models\User;
use App\Support\RouteKey;
use Database\Seeders\DatabaseSeeder;

/*
 * The frontend services (resources/js/Services) call the Activity and Program endpoints with axios
 * (Accept: application/json) and get JSON back; Inertia requests still get redirects.
 */

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@campustrack.test')->first();
    $this->organizer = User::where('email', 'organizer@campustrack.test')->first();
});

it('creates, updates and deletes programs as JSON', function () {
    $this->actingAs($this->admin)
        ->postJson(route('admin.programs.store'), ['program_name' => 'Computer Science', 'abbreviation' => 'bscs'])
        ->assertCreated()
        ->assertJson(['message' => 'Program created successfully.', 'program' => ['abbreviation' => 'BSCS']])
        ->assertSessionHas('success', 'Program created successfully.');

    $program = Program::where('abbreviation', 'BSCS')->firstOrFail();

    $this->actingAs($this->admin)
        ->putJson(route('admin.programs.update', $program), ['program_name' => 'Computer Science', 'abbreviation' => 'CS'])
        ->assertOk()
        ->assertJsonPath('program.abbreviation', 'CS');

    $this->actingAs($this->admin)
        ->postJson(route('admin.programs.store'), ['program_name' => '', 'abbreviation' => 'CS'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['program_name', 'abbreviation']);

    $this->actingAs($this->admin)->deleteJson(route('admin.programs.destroy', $program))->assertOk()->assertJson(['message' => 'Program deleted successfully.']);
    expect(Program::find($program->id))->toBeNull();
});

it('archives a program in use instead of deleting it, with a JSON message', function () {
    $program = Program::where('abbreviation', 'BSIT')->firstOrFail(); // a seeded default program
    $this->organizer->setProgram($program->id);

    $this->actingAs($this->admin)
        ->deleteJson(route('admin.programs.destroy', $program))
        ->assertOk()
        ->assertJson(['archived' => true])
        ->assertJsonPath('message', fn (string $message) => str_starts_with($message, 'Program archived'));
    expect($program->fresh()->isArchived())->toBeTrue();
});

it('manages activities as JSON', function () {
    $slot = [
        'start_date' => now()->addDays(3)->setTime(9, 0)->format('Y-m-d\TH:i'),
        'end_date' => now()->addDays(3)->setTime(10, 0)->format('Y-m-d\TH:i'),
        ...campusPin(),
    ];

    $id = $this->actingAs($this->organizer)
        ->postJson(route('admin.activities.store'), ['title' => 'Service Test', ...$slot])
        ->assertCreated()
        ->assertJson(['message' => 'Activity created successfully!'])
        ->json('activity.id');

    // the reply carries the activity's encrypted key (App\Support\RouteKey), never the plain id
    expect($id)->not->toBeNumeric();
    $activity = ActivitySchedule::findOrFail(RouteKey::decode($id, 'activity'));
    expect($activity->organizer_id)->toBe($this->organizer->id)->and($activity->status)->toBe('pending');

    $this->actingAs($this->organizer)
        ->putJson(route('admin.activities.update', $activity), ['title' => 'Service Test (edited)', 'status' => 'pending', ...$slot])
        ->assertOk()
        ->assertJsonPath('activity.id', $activity->getRouteKey());

    $this->actingAs($this->organizer)->postJson(route('admin.activities.activate', $activity))->assertOk()->assertJsonPath('status', 'active');
    expect($activity->fresh()->status)->toBe('active');

    // another activity organizer's request is refused as JSON
    $other = User::factory()->organizer()->create();
    $this->actingAs($other)->putJson(route('admin.activities.update', $activity), ['title' => 'Nope', 'status' => 'pending', ...$slot])->assertForbidden();

    $this->actingAs($this->organizer)->deleteJson(route('admin.activities.destroy', $activity))->assertOk();
    expect(ActivitySchedule::find($activity->id))->toBeNull();
});

it('still redirects ordinary (Inertia) requests', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.programs.store'), ['program_name' => 'Civil Engineering', 'abbreviation' => 'BSCE'])
        ->assertRedirect(route('admin.programs.index'))
        ->assertSessionHas('success');
});

it('stores plain QR codes and checks the code a QR scan carries', function () {
    $participant = User::where('email', 'participant@campustrack.test')->first();
    $activity = makeActivity([
        'title' => 'QR Check',
        'organizer_id' => $this->organizer->id,
        'start_date' => now()->subMinutes(5),
        'end_date' => now()->addHour(),
        'status' => 'active',
        'qr_code' => 'old-code',
    ]);

    $code = $activity->fresh()->qr_code;
    expect($code)->toBe('old-code')->not->toStartWith('http');

    $this->actingAs($participant)
        ->postJson(route('activities.attendance.scan', $activity), ['source' => 'qr', 'qr_code' => 'wrong-code', 'preflight' => 1, ...atCampus()])
        ->assertUnprocessable()
        ->assertJson(['message' => 'This QR code is no longer valid. Scan the QR code shown at the venue now.']);

    $response = $this->actingAs($participant)->postJson(route('activities.attendance.scan', $activity), ['source' => 'qr', 'qr_code' => $code, 'preflight' => 1, ...atCampus()]);
    expect($response->json('message'))->not->toBe('This QR code is no longer valid. Scan the QR code shown at the venue now.');
});
