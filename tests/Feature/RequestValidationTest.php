<?php

use App\Models\ActivitySchedule;
use App\Models\Program;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Form Request validation (app/Http/Requests/Modules/...).
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    $this->admin = User::where('email', 'admin@campustrack.test')->first();
    $this->organizer = User::where('email', 'organizer@campustrack.test')->first();
    // seeded with the other default programs (ProgramSeeder)
    $this->program = Program::where('abbreviation', 'BSIT')->firstOrFail();

    $this->slot = fn (int $day, int $from, int $to) => [
        'start_date' => now()->addDays($day)->setTime($from, 0)->format('Y-m-d\TH:i'),
        'end_date' => now()->addDays($day)->setTime($to, 0)->format('Y-m-d\TH:i'),
        ...campusPin(),
    ];
});

it('shares a day between activities for different year levels only: first come, first served', function () {
    makeActivity([
        'title' => 'Existing',
        'organizer_id' => $this->organizer->id,
        'start_date' => now()->addDays(2)->setTime(9, 0),
        'end_date' => now()->addDays(2)->setTime(11, 0),
        'status' => 'pending',
        'qr_code' => 'existing',
        'year_levels' => [1, 2],
    ]);
    $date = now()->addDays(2)->format('M d');

    // the other year levels can use the day, even at the same time
    $this->actingAs($this->organizer)
        ->post(route('admin.activities.store'), ['title' => 'Same time', 'year_levels' => [3], ...($this->slot)(2, 9, 11)])
        ->assertSessionHasNoErrors();

    // a year level already taken that day cannot, whatever the time
    $this->actingAs($this->organizer)
        ->post(route('admin.activities.store'), ['title' => 'Later', ...($this->slot)(2, 13, 14)])
        ->assertSessionHasErrors(['schedule' => "{$date} is already taken by “Existing”, “Same time” for 1st Year, 2nd Year, 3rd Year of every program. Still open that day: 4th Year."]);
    $this->actingAs($this->organizer)
        ->post(route('admin.activities.store'), ['title' => 'Fourth years', 'year_levels' => [4], ...($this->slot)(2, 13, 14)])
        ->assertSessionHasNoErrors();
    expect(ActivitySchedule::whereRelation('series', 'title', 'Later')->exists())->toBeFalse();

    // now every year level is taken: the day is full
    $this->actingAs($this->organizer)
        ->post(route('admin.activities.store'), ['title' => 'One more', 'year_levels' => [2], ...($this->slot)(2, 15, 16)])
        ->assertSessionHasErrors(['schedule' => "{$date} is already taken by “Existing” for 2nd Year of every program. No year level is open that day: choose another date."]);
});

it('lets an activity keep its own time slot when edited', function () {
    $activity = makeActivity([
        'title' => 'Mine',
        'organizer_id' => $this->organizer->id,
        'start_date' => now()->addDays(4)->setTime(9, 0),
        'end_date' => now()->addDays(4)->setTime(10, 0),
        'status' => 'pending',
        'qr_code' => 'mine',
    ]);

    $this->actingAs($this->organizer)
        ->put(route('admin.activities.update', $activity), ['title' => 'Mine (renamed)', 'status' => 'pending', ...($this->slot)(4, 9, 10)])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.activities.show', $activity));
});

it('validates activity fields', function () {
    $this->actingAs($this->organizer)
        ->post(route('admin.activities.store'), [
            'title' => '',
            'start_date' => now()->subDay()->format('Y-m-d\TH:i'),
            'end_date' => now()->subDays(2)->format('Y-m-d\TH:i'),
            'program_scope' => 'specific',
            'geofence_radius' => 5,
        ])
        ->assertSessionHasErrors([
            'title',
            'start_date' => 'The activity cannot start in the past.',
            'end_date' => 'The end time must be after the start time.',
            'program_ids' => 'Please select at least one program.',
            'latitude' => 'Set the activity location on the map.',
            'geofence_radius' => 'The geofence radius must be at least 10 meters.',
        ]);
});

it('only lets the owning activity organizer update an activity', function () {
    $activity = makeActivity([
        'title' => 'Admin owned',
        'organizer_id' => $this->admin->id,
        'start_date' => now()->addDays(5)->setTime(9, 0),
        'end_date' => now()->addDays(5)->setTime(10, 0),
        'status' => 'pending',
        'qr_code' => 'admin-owned',
    ]);

    $this->actingAs($this->organizer)
        ->put(route('admin.activities.update', $activity), ['title' => 'Hijacked', 'status' => 'pending', ...($this->slot)(5, 9, 10)])
        ->assertForbidden();

    expect($activity->fresh()->title)->toBe('Admin owned');
});

it('normalises and validates programs', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.programs.store'), ['program_name' => '  Computer Science ', 'abbreviation' => ' bscs '])
        ->assertSessionHasNoErrors();

    expect(Program::where('abbreviation', 'BSCS')->value('program_name'))->toBe('Computer Science');

    $this->actingAs($this->admin)
        ->post(route('admin.programs.store'), ['program_name' => 'Another', 'abbreviation' => 'bsit'])
        ->assertSessionHasErrors('abbreviation');

    $this->actingAs($this->admin)
        ->post(route('admin.programs.store'), ['program_name' => 'Bad', 'abbreviation' => '#BAD'])
        ->assertSessionHasErrors('abbreviation');
});

it('validates users and imports', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.users.store'), ['first_name' => 'Dup', 'email' => 'admin@campustrack.test', 'password' => 'short', 'role' => 'Nope'])
        ->assertSessionHasErrors(['last_name', 'email', 'password', 'role']);

    $this->actingAs($this->admin)
        ->put(route('admin.users.update', $this->organizer), ['first_name' => 'Activity', 'last_name' => 'Organizer', 'email' => 'organizer@campustrack.test', 'role' => 'Activity Organizer'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)
        ->post(route('admin.users.import'), ['import_file' => UploadedFile::fake()->create('users.pdf', 10)])
        ->assertSessionHasErrors([
            'import_file' => 'Upload a CSV, XLSX, or XLS file.',
            'guidelines_accepted' => 'Confirm that you have read the import guidelines.',
        ]);
});

it('answers invalid scans with JSON errors', function () {
    $activity = makeActivity([
        'title' => 'Scan me',
        'organizer_id' => $this->admin->id,
        'start_date' => now()->subMinutes(5),
        'end_date' => now()->addHour(),
        'status' => 'active',
        'qr_code' => 'scan-me',
    ]);
    $participant = User::where('email', 'participant@campustrack.test')->first();

    $this->actingAs($participant)
        ->postJson(route('activities.attendance.scan', $activity), ['latitude' => 200, 'source' => 'other'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['latitude', 'source']);
});

it('previews an import, then creates only the selected users on commit', function () {
    $this->travelTo('2026-10-01 09:00'); // inside the seeded 1st semester of SY 2026-2027
    $program = $this->program->abbreviation;
    $csv = "ID Number,Firstname,Middlename,Lastname,Suffix,email,Program,Year Level\n"
        ."2026-00101,Juan,Santos,Dela Cruz,Jr.,juan@example.com,{$program},3rd Year\n"
        ."2026-00102,Maria,,Santos,,maria@example.com,{$program},2\n"
        ."2026-00103,Pedro,,Reyes,,admin@campustrack.test,{$program},1\n"
        .",,,Nameless,,not-an-email,NOPE,9\n"
        // an ID number an account already has
        ."EMP-0001,Rita,,Cruz,,rita@example.com,{$program},1\n";
    $file = UploadedFile::fake()->createWithContent('users.csv', $csv);

    $response = $this->actingAs($this->admin)
        ->post(route('admin.users.import'), ['import_file' => $file, 'guidelines_accepted' => true]);

    $token = Str::afterLast($response->headers->get('Location'), '/');
    $response->assertRedirect(route('admin.users.import.preview', $token));
    expect(User::whereIn('email', ['juan@example.com', 'maria@example.com'])->exists())->toBeFalse();

    $this->actingAs($this->admin)->get(route('admin.users.import.preview', $token))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Users/ImportPreview')
            ->has('rows', 5)
            ->where('counts.ready', 2)
            ->where('counts.duplicate', 2)
            ->where('rows.0.id_number', '2026-00101')
            ->where('rows.4.reason', 'ID number is already registered.')
            ->where('counts.invalid', 1)
            ->where('rows.2.reason', 'Email is already registered.')
            ->where('rows.0.program', $program)
            ->where('rows.0.year_level', 3)
            // an unknown program and a year level out of 1-4 make a row invalid
            ->where('rows.3.reason', fn (string $reason) => str_contains($reason, 'The ID number field is required.') && str_contains($reason, 'Program "NOPE" does not exist.') && str_contains($reason, 'The year level must be 1, 2, 3 or 4.')));

    // another administrator cannot see or commit someone else's upload
    $otherAdmin = User::factory()->admin()->create();
    $this->actingAs($otherAdmin)->get(route('admin.users.import.preview', $token))->assertNotFound();

    $this->actingAs($this->admin)->post(route('admin.users.import.commit', $token), ['rows' => []])
        ->assertSessionHasErrors(['rows' => 'Select at least one user to import.']);

    // keep Juan (row 2), leave Maria (row 3) out: one account = one job in a batch
    $commit = $this->actingAs($this->admin)->post(route('admin.users.import.commit', $token), ['rows' => [2]]);
    $batchId = Str::afterLast($commit->headers->get('Location'), '/');
    $commit->assertRedirect(route('admin.users.import.progress', $batchId));

    // the test queue runs jobs right away, so the batch is already at 100 %
    $this->actingAs($this->admin)->get(route('admin.users.import.progress', $batchId))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Users/ImportProgress')
            ->where('batch.total', 1)
            ->where('batch.progress', 100)
            ->where('batch.created', 1)
            ->where('batch.finished', true));

    // only the administrator who started it can watch it
    $this->actingAs($otherAdmin)->get(route('admin.users.import.progress', $batchId))->assertNotFound();

    $this->actingAs($this->admin)->get(route('admin.users.import.finish', $batchId))
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHas('import_summary.imported', 1)
        ->assertSessionHas('import_summary.failed', 3);

    $juan = User::where('email', 'juan@example.com')->firstOrFail();
    expect($juan->hasRole('Participant'))->toBeTrue()
        ->and($juan->program_id)->toBe($this->program->id)
        ->and($juan->profile->last_name)->toBe('Dela Cruz')
        ->and($juan->profile->middle_name)->toBe('Santos')
        ->and($juan->profile->suffix)->toBe('Jr.')
        ->and($juan->name)->toBe('Juan Santos Dela Cruz Jr.')
        ->and($juan->id_number)->toBe('2026-00101')
        // the row's own year level
        ->and($juan->currentEnrollment?->year_level)->toBe(3)
        ->and(User::where('email', 'maria@example.com')->exists())->toBeFalse();

    // a committed import cannot be committed again
    $this->actingAs($this->admin)->post(route('admin.users.import.commit', $token), ['rows' => [3]])->assertNotFound();
});

it('cancels a previewed import without creating users', function () {
    $file = UploadedFile::fake()->createWithContent('users.csv', "ID Number,Firstname,Middlename,Lastname,Suffix,email,Program,Year Level\n2026-00201,Ana,,Lim,,ana.lim@example.com,{$this->program->abbreviation},1\n");

    $token = Str::afterLast($this->actingAs($this->admin)
        ->post(route('admin.users.import'), ['import_file' => $file, 'guidelines_accepted' => true])
        ->headers->get('Location'), '/');

    $this->actingAs($this->admin)->delete(route('admin.users.import.cancel', $token))
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHas('info');

    expect(User::where('email', 'ana.lim@example.com')->exists())->toBeFalse();
    $this->actingAs($this->admin)->get(route('admin.users.import.preview', $token))->assertNotFound();
});

it('edits rows during the import review and checks them again', function () {
    $program = $this->program->abbreviation;
    $csv = "ID Number,Firstname,Middlename,Lastname,Suffix,email,Program,Year Level\n"
        ."2026-00301,Juan,,Dela Cruz,,juan@example.com,{$program},1\n"
        ."2026-00302,,,Missing,,bad-email,{$program},1\n";
    $file = UploadedFile::fake()->createWithContent('users.csv', $csv);
    $token = Str::afterLast($this->actingAs($this->admin)
        ->post(route('admin.users.import'), ['import_file' => $file, 'guidelines_accepted' => true])
        ->headers->get('Location'), '/');

    // the edit itself is validated
    $this->actingAs($this->admin)
        ->patch(route('admin.users.import.rows.update', [$token, 3]), ['id_number' => '', 'first_name' => '', 'last_name' => 'Missing', 'email' => 'nope', 'program' => 'NOPE', 'year_level' => 7])
        ->assertSessionHasErrors(['id_number', 'first_name', 'email', 'program', 'year_level']);

    // fixing the invalid row makes it ready (email is normalised)
    $this->actingAs($this->admin)
        ->patch(route('admin.users.import.rows.update', [$token, 3]), ['id_number' => ' 2026-00302 ', 'first_name' => ' Rosa ', 'last_name' => 'Lopez', 'email' => 'Rosa.Lopez@Example.com', 'program' => strtolower($program), 'year_level' => 4])
        ->assertRedirect(route('admin.users.import.preview', $token));

    $this->actingAs($this->admin)->get(route('admin.users.import.preview', $token))
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts.ready', 2)
            ->where('rows.1.first_name', 'Rosa')
            ->where('rows.1.email', 'rosa.lopez@example.com')
            ->where('rows.1.status', 'ready'));

    // changing an email to one already registered marks it as a duplicate
    $this->actingAs($this->admin)
        ->patch(route('admin.users.import.rows.update', [$token, 2]), ['id_number' => '2026-00301', 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'admin@campustrack.test', 'program' => $program, 'year_level' => 1]);

    $this->actingAs($this->admin)->get(route('admin.users.import.preview', $token))
        ->assertInertia(fn (Assert $page) => $page->where('counts.ready', 1)->where('rows.0.status', 'duplicate'));

    // unknown rows are not found
    $this->actingAs($this->admin)
        ->patch(route('admin.users.import.rows.update', [$token, 99]), ['id_number' => 'X-1', 'first_name' => 'A', 'last_name' => 'B', 'email' => 'a@b.com', 'program' => $program, 'year_level' => 1])
        ->assertNotFound();

    // the edited values are what gets created
    $this->actingAs($this->admin)->post(route('admin.users.import.commit', $token), ['rows' => [3]])->assertRedirect();
    $rosa = User::where('email', 'rosa.lopez@example.com')->first();
    expect($rosa?->profile->first_name)->toBe('Rosa')
        ->and($rosa->id_number)->toBe('2026-00302')
        ->and($rosa->currentEnrollment?->year_level)->toBe(4);
});
