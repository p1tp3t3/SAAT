<?php

use App\Models\Activity;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Models\User;
use App\Services\AttendancePredictionService;
use App\Services\EnrollmentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    $this->admin = User::where('email', 'admin@campustrack.test')->first();
    $this->manager = User::where('email', 'organizer@campustrack.test')->first();
    $this->participant = User::where('email', 'participant@campustrack.test')->first();

    // seeded with the other default programs (ProgramSeeder)
    $this->program = Program::where('abbreviation', 'BSIT')->firstOrFail();
    $this->participant->setProgram($this->program->id);

    $this->activity = makeActivity([
        'title' => 'Orientation',
        'manager_id' => $this->manager->id,
        'start_date' => now()->subMinutes(10),
        'end_date' => now()->addHour(),
        'status' => 'active',
        'qr_code' => 'abc123',
        'program_scope' => 'specific',
        'program_ids' => [$this->program->id],
    ]);
});

it('shows the analytics of an activity with its title, each day and the check-in times', function () {
    $checkIn = $this->activity->start_date->copy()->addMinutes(5);
    Attendance::create(['activity_id' => $this->activity->id, 'user_id' => $this->participant->id, 'check_in_time' => $checkIn, 'status' => 'present']);

    $this->actingAs($this->manager)->get(route('admin.activities.analytics', $this->activity))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Analytics/Activity', false)
            ->where('activity.title', 'Orientation')
            ->where('activity.status', 'active')
            ->where('activity.days', 1)
            ->has('days', 1)
            ->where('days.0.attended', 1)
            ->has('checkInTimes', 1)
            ->where('checkInTimes.0.count', 1));
});

it('gives activity managers an analytics overview of their own activities', function () {
    $workshop = makeActivity([
        'title' => 'Workshop', 'manager_id' => $this->manager->id, 'status' => 'completed', 'qr_code' => 'workshop',
        'start_date' => now()->subDays(3), 'end_date' => now()->subDays(3)->addHours(2),
    ]);
    Attendance::create(['activity_id' => $workshop->id, 'user_id' => $this->participant->id, 'check_in_time' => $workshop->start_date, 'status' => 'present']);
    // someone else's activity is not part of it
    makeActivity([
        'title' => 'Other Manager Event', 'manager_id' => $this->admin->id, 'status' => 'completed', 'qr_code' => 'other',
        'start_date' => now()->subDays(5), 'end_date' => now()->subDays(5)->addHour(),
    ]);

    $this->actingAs($this->manager)->get(route('admin.analytics'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ActivityManager/Analytics', false)
            ->where('activityCount', 2)
            ->has('trend', 1)
            ->where('trend.0.title', 'Workshop')
            ->has('byYearLevel', 4)
            ->where('needsAttention', fn ($students) => collect($students)->contains('id', $this->participant->id))
            ->where('predictions', fn ($predictions) => collect($predictions)->contains('user_id', $this->participant->id)));

    // narrowed to one program
    $this->actingAs($this->manager)->get(route('admin.analytics', ['program' => $this->program->id]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedProgram', $this->program->id)
            ->where('byProgram', fn ($programs) => collect($programs)->pluck('label')->all() === ['BSIT']));

    // their participants: attendance at their activities (the workshop: attended) and the predicted risk
    $this->actingAs($this->manager)->get(route('admin.participants.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ActivityManager/Participants', false)
            ->where('activityCount', 2)
            ->where('participants', fn ($rows) => collect($rows)->contains(fn ($row) => $row['id'] === $this->participant->id
                && $row['eligible'] === 1 && $row['attended'] === 1 && ! array_key_exists('late', $row) && array_key_exists('risk', $row['prediction']))));

    // administrators and students do not have them
    foreach (['admin.analytics', 'admin.participants.index'] as $name) {
        $this->actingAs($this->admin)->get(route($name))->assertForbidden();
        $this->actingAs($this->participant)->get(route($name))->assertForbidden();
    }
});

it('renders every administrator page', function () {
    $pages = [
        route('dashboard') => 'Admin/Dashboard',
        route('admin.activity-logs.index') => 'Admin/ActivityLogs/Index',
        route('admin.activities.index') => 'Shared/Activities/Index',
        route('admin.activities.create') => 'Shared/Activities/Create',
        route('admin.activities.show', $this->activity) => 'Shared/Activities/Show',
        route('admin.activities.edit', $this->activity) => 'Shared/Activities/Edit',
        route('admin.programs.index') => 'Admin/Programs/Index',
        route('admin.programs.create') => 'Admin/Programs/Form',
        route('admin.users.index') => 'Admin/Users/Index',
        route('admin.users.create') => 'Admin/Users/Form',
        route('admin.users.show', $this->participant) => 'Admin/Users/Show',
        route('admin.users.edit', $this->participant) => 'Admin/Users/Form',
        route('admin.settings.index') => 'Admin/Settings/Index',
        route('admin.school-years.index') => 'Admin/SchoolYears/Index',
        route('notifications.index') => 'Shared/Notifications/Index',
    ];

    foreach ($pages as $url => $component) {
        $this->actingAs($this->admin)->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component, false));
    }

    // participants, analytics and reports are the activity managers'
    foreach ([route('admin.participants.index'), route('admin.reports.summary'), route('admin.analytics'), route('admin.activities.analytics', $this->activity)] as $url) {
        $this->actingAs($this->admin)->get($url)->assertForbidden();
    }
});

it('renders every activity manager page', function () {
    $pages = [
        route('admin.activities.index') => 'Shared/Activities/Index',
        route('admin.activities.create') => 'Shared/Activities/Create',
        route('admin.activities.show', $this->activity) => 'Shared/Activities/Show',
        route('admin.activities.edit', $this->activity) => 'Shared/Activities/Edit',
        route('admin.activities.analytics', $this->activity) => 'Shared/Analytics/Activity',
        route('admin.reports.summary') => 'Shared/Reports/Summary',
        route('admin.reports.attendance') => 'Shared/Reports/Attendance',
        route('admin.reports.activities') => 'Shared/Reports/Activities',
        route('admin.reports.participation') => 'Shared/Reports/Participation',
    ];

    foreach ($pages as $url => $component) {
        $this->actingAs($this->manager)->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component, false));
    }
});

it('scopes activity managers to their own activities and blocks admin-only pages', function () {
    $this->actingAs($this->manager)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->component('ActivityManager/Dashboard', false)->where('stats.total_activities', 1));

    $this->actingAs($this->manager)->get(route('admin.activities.show', $this->activity))->assertOk();

    // student analytics are the activity manager's (the participant can attend their Orientation), not the admin's
    $this->actingAs($this->manager)->get(route('admin.participants.analytics', $this->participant))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Shared/Analytics/Participant', false));
    $this->actingAs($this->admin)->get(route('admin.participants.analytics', $this->participant))->assertForbidden();
    $this->actingAs($this->manager)->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs($this->manager)->get(route('admin.programs.index'))->assertForbidden();
});

it('renders the participant pages', function () {
    foreach ([
        route('dashboard') => 'Participant/Dashboard',
        route('participant.scanner') => 'Participant/Scanner',
        route('participant.history') => 'Participant/History',
        route('participant.activities.index') => 'Participant/Activities',
        route('notifications.index') => 'Shared/Notifications/Index',
        route('participant.activities.show', $this->activity) => 'Participant/Activity',
        route('profile.show') => 'Profile/Show',
    ] as $url => $component) {
        $this->actingAs($this->participant)->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component, false));
    }

    $this->actingAs($this->participant)->get(route('admin.dashboard'))->assertForbidden();
    $this->get(route('notifications.index'))->assertOk(); // still signed in as the participant
    auth()->logout();
    $this->get(route('notifications.index'))->assertRedirect(route('login'));
});

it('serves every role its dashboard at /dashboard and redirects the old addresses there', function () {
    expect(route('dashboard', absolute: false))->toBe('/dashboard');

    $this->actingAs($this->manager)->get('/admin')->assertRedirect('/dashboard');
    $this->actingAs($this->participant)->get('/participant')->assertRedirect('/dashboard');
    $this->actingAs($this->participant)->get('/admin')->assertForbidden();
});

it('records a time in with a face photo and adds the user to the roster', function () {
    Storage::fake('local');
    $url = route('activities.attendance.scan', $this->activity);

    $scan = ['source' => 'qr', 'qr_code' => 'abc123', ...atCampus()];

    // students check in only by scanning the activity's QR code
    $this->actingAs($this->participant)->postJson($url, ['preflight' => 1])
        ->assertStatus(422)->assertJson(['message' => "Scan the activity's QR code to check in."]);
    $this->actingAs($this->participant)->postJson($url, ['source' => 'manual', 'preflight' => 1])->assertStatus(422);
    $this->actingAs($this->participant)->postJson($url, ['source' => 'qr', 'qr_code' => 'wrong', 'preflight' => 1])
        ->assertStatus(422)->assertJson(['message' => 'The activity QR code is invalid.']);

    $this->actingAs($this->participant)->postJson($url, [...$scan, 'preflight' => 1])
        ->assertOk()->assertJson(['preflight' => true, 'mode' => 'time-in']);

    $this->actingAs($this->participant)->postJson($url, $scan)->assertStatus(422);

    $this->actingAs($this->participant)->post($url, [
        ...$scan,
        'face_photo' => UploadedFile::fake()->image('face.jpg'),
    ], ['Accept' => 'application/json'])->assertOk()->assertJson(['success' => true, 'status' => 'present']);

    expect(Attendance::where('user_id', $this->participant->id)->count())->toBe(1);

    $this->actingAs($this->participant)->postJson($url, [...$scan, 'preflight' => 1])->assertStatus(409);
});

it('refuses participants outside the targeted programs', function () {
    $outsider = User::factory()->create();
    $outsider->addRole('Participant');

    $this->actingAs($outsider)->get(route('participant.activities.show', $this->activity))->assertNotFound();
    $this->actingAs($outsider)->postJson(route('activities.attendance.scan', $this->activity), ['source' => 'qr', 'qr_code' => 'abc123', 'preflight' => 1, ...atCampus()])->assertForbidden();
});

it('creates and updates activities with program targeting', function () {
    $this->actingAs($this->manager)->post(route('admin.activities.store'), [
        'title' => 'Seminar',
        'start_date' => now()->addDays(3)->setTime(9, 0)->format('Y-m-d\TH:i'),
        'end_date' => now()->addDays(3)->setTime(11, 0)->format('Y-m-d\TH:i'),
        'program_scope' => 'specific',
        'program_ids' => [$this->program->id],
        ...campusPin(),
    ])->assertRedirect(route('admin.activities.index'));

    $seminar = Activity::where('title', 'Seminar')->firstOrFail();
    expect($seminar->programIds())->toBe([$this->program->id])
        ->and($seminar->isEligibleFor($this->participant))->toBeTrue();

    $this->actingAs($this->manager)->put(route('admin.activities.update', $seminar), [
        'title' => 'Seminar (updated)',
        'start_date' => $seminar->start_date->format('Y-m-d\TH:i'),
        'end_date' => $seminar->end_date->format('Y-m-d\TH:i'),
        ...campusPin(),
        'status' => 'pending',
        'program_scope' => 'all',
    ])->assertRedirect(route('admin.activities.show', $seminar));

    expect($seminar->fresh()->program_scope)->toBe('all')->and($seminar->fresh()->program_ids)->toBeNull();
});

it('manages users through profiles and the user_program table', function () {
    $this->travelTo('2026-10-01 09:00'); // inside the seeded 1st semester of SY 2026-2027

    $ana = [
        'first_name' => 'Ana',
        'middle_name' => 'Reyes',
        'last_name' => 'Cruz',
        'suffix' => 'Jr.',
        'email' => 'ana@example.com',
        'password' => 'Secret-Password-123',
        'role' => 'Participant',
        'program_id' => $this->program->id,
    ];
    // a participant needs a program and a year level
    $this->actingAs($this->admin)->post(route('admin.users.store'), [...$ana, 'program_id' => null])
        ->assertSessionHasErrors(['program_id' => 'Choose the program of this participant.', 'year_level' => 'Choose the year level of this participant.']);
    $this->actingAs($this->admin)->post(route('admin.users.store'), $ana)->assertSessionHasErrors(['year_level' => 'Choose the year level of this participant.']);
    $this->actingAs($this->admin)->post(route('admin.users.store'), [...$ana, 'year_level' => 2])->assertRedirect(route('admin.users.index'));

    $ana = User::where('email', 'ana@example.com')->firstOrFail();
    expect($ana->hasRole('Participant'))->toBeTrue()
        ->and($ana->program_id)->toBe($this->program->id)
        ->and($ana->profile->first_name)->toBe('Ana')
        ->and($ana->profile->middle_name)->toBe('Reyes')
        ->and($ana->profile->suffix)->toBe('Jr.')
        ->and($ana->name)->toBe('Ana Reyes Cruz Jr.')
        ->and($ana->currentEnrollment->year_level)->toBe(2)
        ->and($ana->currentEnrollment->semester->label())->toBe('1st Semester, SY 2026-2027');

    // an activity manager (or administrator) has no program, even when one is sent
    $this->actingAs($this->admin)->post(route('admin.users.store'), [
        'first_name' => 'Leo', 'last_name' => 'Tan', 'email' => 'leo@example.com', 'password' => 'Secret-Password-123',
        'role' => 'Activity Manager', 'program_id' => $this->program->id,
    ])->assertSessionHasNoErrors();
    expect(User::where('email', 'leo@example.com')->firstOrFail()->program_id)->toBeNull();

    // in use: archived, not deleted
    $this->actingAs($this->admin)->delete(route('admin.programs.destroy', $this->program))->assertSessionHas('success');
    expect($this->program->fresh()->isArchived())->toBeTrue();
});

it('gives a program head read-only attendance of the programs they hold', function () {
    $head = User::where('email', 'programhead@campustrack.test')->firstOrFail();
    expect($head->headedPrograms->pluck('abbreviation')->all())->toBe(['BSHM', 'BSTM']);

    $bshm = Program::where('abbreviation', 'BSHM')->firstOrFail();
    $bstm = Program::where('abbreviation', 'BSTM')->firstOrFail();
    $student = User::factory()->participant()->create(['name' => 'Hotel Student']);
    $student->setProgram($bshm->id);

    $seminar = makeActivity([
        'title' => 'Hospitality Seminar',
        'manager_id' => $this->manager->id,
        'start_date' => now()->subDays(2),
        'end_date' => now()->subDays(2)->addHours(2),
        'status' => 'completed',
        'qr_code' => 'hm-seminar',
        'program_scope' => 'specific',
        'program_ids' => [$bshm->id],
    ]);
    Attendance::create(['activity_id' => $seminar->id, 'user_id' => $student->id, 'check_in_time' => now()->subDays(2), 'status' => 'present']);

    $this->actingAs($head)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ProgramHead/Dashboard', false)
            ->has('programs', 2)
            ->where('summary.students', 1)
            ->where('summary.attended', 1)
            ->where('summary.attendance_rate', 100));

    // the BSIT-only orientation is not theirs
    $this->actingAs($head)->get(route('program-head.attendance'))
        ->assertInertia(fn (Assert $page) => $page->component('ProgramHead/Attendance', false)
            ->where('activities', fn ($activities) => collect($activities)->pluck('title')->contains('Hospitality Seminar')
                && ! collect($activities)->pluck('title')->contains('Orientation')));

    $this->actingAs($head)->get(route('program-head.activity', $seminar))
        ->assertInertia(fn (Assert $page) => $page->component('ProgramHead/Activity', false)
            ->has('roster', 1)
            ->where('roster.0.status', 'present')
            ->where('roster.0.program', 'BSHM'));
    $this->actingAs($head)->get(route('program-head.activity', $this->activity))->assertNotFound();

    $this->actingAs($head)->get(route('program-head.students'))
        ->assertInertia(fn (Assert $page) => $page->component('ProgramHead/Students', false)->has('students', 1));
    // narrowed to BSTM: nobody yet
    $this->actingAs($head)->get(route('program-head.students', ['program' => $bstm->id]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedProgram', $bstm->id)->has('students', 0));

    // their own analytics: the seminar in the trend, BSHM in the program breakdown
    $this->actingAs($head)->get(route('program-head.analytics'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ProgramHead/Analytics', false)
            ->where('summary.attendance_rate', 100)
            ->has('trend', 1)
            ->where('trend.0.title', 'Hospitality Seminar')
            ->has('byYearLevel', 4)
            ->where('byProgram.0.label', 'BSHM')
            ->has('needsAttention', 1)
            ->where('predictions.0.user_id', $student->id)
            ->has('predictions.0.predicted_attendance'));
    $this->actingAs($this->participant)->get(route('program-head.analytics'))->assertForbidden();

    $this->actingAs($head)->get(route('program-head.students.analytics', $student))->assertOk();
    $this->actingAs($head)->get(route('program-head.students.analytics', $this->participant))->assertForbidden();

    // other people's activities are not theirs to manage; students cannot open program head pages
    $this->actingAs($head)->get(route('admin.activities.show', $seminar))->assertForbidden();
    $this->actingAs($this->participant)->get(route('program-head.attendance'))->assertForbidden();
});

it('lets a program head create activities for the programs they head only', function () {
    $head = User::where('email', 'programhead@campustrack.test')->firstOrFail();
    $bshm = Program::where('abbreviation', 'BSHM')->firstOrFail();
    $slot = [
        'start_date' => now()->addDays(6)->setTime(9, 0)->format('Y-m-d\TH:i'),
        'end_date' => now()->addDays(6)->setTime(11, 0)->format('Y-m-d\TH:i'),
        ...campusPin(),
    ];

    // the form offers only their programs
    $this->actingAs($head)->get(route('admin.activities.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('programs', fn ($programs) => collect($programs)->pluck('abbreviation')->sort()->values()->all() === ['BSHM', 'BSTM']));

    // not every program, and not someone else's program
    $this->actingAs($head)->post(route('admin.activities.store'), ['title' => 'Open to all', 'program_scope' => 'all', ...$slot])
        ->assertSessionHasErrors('program_scope');
    $this->actingAs($head)->post(route('admin.activities.store'), ['title' => 'BSIT too', 'program_scope' => 'specific', 'program_ids' => [$this->program->id], ...$slot])
        ->assertSessionHasErrors('program_ids.0');

    // the maximum participants left blank: the Settings page's default, which the form shows as its placeholder
    Cache::put('max_participants_default', 150, now()->addDay());
    $this->actingAs($head)->get(route('admin.activities.create'))->assertInertia(fn (Assert $page) => $page->where('defaults.max_participants', 150));

    $this->actingAs($head)->post(route('admin.activities.store'), ['title' => 'HM Night', 'program_scope' => 'specific', 'program_ids' => [$bshm->id], ...$slot])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.activities.index'));
    $night = Activity::where('title', 'HM Night')->firstOrFail();
    expect($night->manager_id)->toBe($head->id)->and($night->programIds())->toBe([$bshm->id])->and($night->max_participants)->toBe(150);

    // they run it (list, page, edit) like an activity manager; only theirs are listed
    $this->actingAs($head)->get(route('admin.activities.index'))
        ->assertInertia(fn (Assert $page) => $page->has('activities', 1)->where('activities.0.title', 'HM Night'));
    $this->actingAs($head)->get(route('admin.activities.show', $night))->assertOk();
    $this->actingAs($head)->put(route('admin.activities.update', $night), ['title' => 'HM Night (moved)', 'status' => 'pending', 'program_scope' => 'specific', 'program_ids' => [$bshm->id], ...$slot])
        ->assertSessionHasNoErrors();
    expect($night->fresh()->title)->toBe('HM Night (moved)');
    $this->actingAs($head)->get(route('admin.activities.show', $this->activity))->assertForbidden();

    // the activity manager's pages stay theirs
    $this->actingAs($head)->get(route('admin.reports.summary'))->assertForbidden();
    $this->actingAs($head)->get(route('admin.participants.index'))->assertForbidden();
});

it('lets an administrator give a program head several programs', function () {
    $ids = Program::whereIn('abbreviation', ['BSN', 'BEED'])->pluck('id')->all();

    $this->actingAs($this->admin)->post(route('admin.users.store'), [
        'first_name' => 'Nursing',
        'last_name' => 'Head',
        'email' => 'nursing.head@example.com',
        'password' => 'Password123!',
        'role' => 'Program Head',
    ])->assertSessionHasErrors(['program_ids' => 'Choose at least one program for this Program Head.']);

    $this->actingAs($this->admin)->post(route('admin.users.store'), [
        'first_name' => 'Nursing',
        'last_name' => 'Head',
        'email' => 'nursing.head@example.com',
        'password' => 'Password123!',
        'role' => 'Program Head',
        'program_ids' => $ids,
    ])->assertSessionHasNoErrors();

    $head = User::where('email', 'nursing.head@example.com')->firstOrFail();
    expect($head->hasRole('Program Head'))->toBeTrue()
        ->and($head->headedPrograms->pluck('abbreviation')->sort()->values()->all())->toBe(['BEED', 'BSN'])
        ->and($head->program_id)->toBeNull();
});

it('adds the next school year automatically and finds the current semester by date', function () {
    // SY 2026-2027 (seeded) ends May 31, 2027: in September 2027 the next one is created by itself
    $this->travelTo('2027-09-15 09:00');
    expect(Semester::current()->label())->toBe('1st Semester, SY 2027-2028');

    $year = SchoolYear::where('name', '2027-2028')->firstOrFail();
    expect($year->start_date->toDateString())->toBe('2027-06-01')
        ->and($year->end_date->toDateString())->toBe('2028-05-31')
        ->and($year->semesters->map(fn (Semester $semester) => [$semester->term, $semester->start_date->toDateString(), $semester->end_date->toDateString()])->all())
        ->toBe([['first', '2027-06-01', '2027-12-31'], ['second', '2028-01-01', '2028-05-31']]);

    // the administrator adjusts the semester dates; the school year follows them
    $this->actingAs($this->admin)->put(route('admin.school-years.semesters.update', $year), [
        'first_start' => '2027-08-01', 'first_end' => '2027-12-20', 'second_start' => '2028-01-05', 'second_end' => '2028-05-31',
    ])->assertSessionHasNoErrors();
    expect($year->fresh()->start_date->toDateString())->toBe('2027-08-01');

    // they may not overlap another school year
    $this->actingAs($this->admin)->put(route('admin.school-years.semesters.update', $year), [
        'first_start' => '2027-05-01', 'first_end' => '2027-12-20', 'second_start' => '2028-01-05', 'second_end' => '2028-05-31',
    ])->assertSessionHasErrors('first_start');

    // the list shows the upcoming school year too (its semesters can be edited ahead of time)
    $this->actingAs($this->admin)->get(route('admin.school-years.index'))
        ->assertInertia(fn (Assert $page) => $page->component('Admin/SchoolYears/Index', false)
            ->has('schoolYears', 3)
            ->where('current', '1st Semester, SY 2027-2028')
            ->where('schoolYears.0.name', '2028-2029')
            ->where('schoolYears.0.phase', 'upcoming')
            ->where('schoolYears.1.phase', 'current')
            ->where('schoolYears.2.phase', 'ended'));

    $next = SchoolYear::where('name', '2028-2029')->firstOrFail();
    $this->actingAs($this->admin)->put(route('admin.school-years.semesters.update', $next), [
        'first_start' => '2028-08-01', 'first_end' => '2028-12-20', 'second_start' => '2029-01-08', 'second_end' => '2029-05-30',
    ])->assertSessionHasNoErrors();
    expect($next->semesters()->where('term', 'second')->first()->start_date->toDateString())->toBe('2029-01-08');

    // years later, every missing school year is added
    $this->travelTo('2030-02-10 09:00');
    expect(Semester::current()->label())->toBe('2nd Semester, SY 2029-2030')
        ->and(SchoolYear::orderBy('start_date')->pluck('name')->all())->toBe(['2026-2027', '2027-2028', '2028-2029', '2029-2030', '2030-2031']);
});

it('keeps a student enrollment history with their previous programs and year levels', function () {
    $this->travelTo('2027-09-15 09:00');
    $current = Semester::current(); // 1st semester of SY 2027-2028, added automatically
    $previous = Semester::whereHas('schoolYear', fn ($query) => $query->where('name', '2026-2027'))->where('term', 'first')->firstOrFail();
    $bsba = Program::where('abbreviation', 'BSBA')->firstOrFail();

    // last school year: 1st year BSIT (history only: the current program stays)
    $this->actingAs($this->admin)->post(route('admin.users.enrollments.store', $this->participant), [
        'semester_id' => $previous->id, 'program_id' => $this->program->id, 'year_level' => 1, 'status' => 'enrolled',
    ])->assertSessionHasNoErrors();
    // now: shifted to 2nd year BSBA (the current semester changes the current program)
    $this->actingAs($this->admin)->post(route('admin.users.enrollments.store', $this->participant), [
        'semester_id' => $current->id, 'program_id' => $bsba->id, 'year_level' => 2, 'status' => 'enrolled',
    ])->assertSessionHasNoErrors();

    $student = $this->participant->fresh();
    expect($student->program_id)->toBe($bsba->id)
        ->and($student->currentEnrollment->year_level)->toBe(2)
        ->and($student->enrollments->map(fn (Enrollment $enrollment) => [$enrollment->semester->label(), $enrollment->program->abbreviation, $enrollment->year_level])->all())
        ->toBe([['1st Semester, SY 2027-2028', 'BSBA', 2], ['1st Semester, SY 2026-2027', 'BSIT', 1]]);

    $this->actingAs($this->admin)->get(route('admin.users.show', $student))
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Users/Show', false)
            ->has('enrollments', 2)
            ->where('enrollments.0.is_current', true)
            ->where('enrollments.1.program', 'BSIT'));
});

it('validates semester dates so school years stay in order and today stays covered', function () {
    $this->travelTo('2027-09-15 09:00');
    Semester::current(); // adds SY 2027-2028 (current) and 2028-2029 (upcoming)
    $current = SchoolYear::where('name', '2027-2028')->firstOrFail();
    $ended = SchoolYear::where('name', '2026-2027')->firstOrFail();
    $put = fn (SchoolYear $year, array $dates) => $this->actingAs($this->admin)->put(route('admin.school-years.semesters.update', $year), array_combine(
        ['first_start', 'first_end', 'second_start', 'second_end'],
        $dates,
    ));

    $put($ended, ['2026-08-01', '2026-12-31', '2027-01-01', '2027-05-31'])->assertSessionHasErrors(['first_start' => 'SY 2026-2027 has ended, so its dates can no longer be changed.']);
    $put($current, ['2027-08-01', '2027-07-01', '2028-01-05', '2028-05-31'])->assertSessionHasErrors(['first_end' => 'The 1st semester must end after it starts.']);
    $put($current, ['2027-08-01', '2028-01-10', '2028-01-05', '2028-05-31'])->assertSessionHasErrors(['second_start' => 'The 2nd semester must start after the 1st semester ends.']);
    $put($current, ['2027-08-01', '2027-08-10', '2028-01-05', '2028-05-31'])->assertSessionHasErrors(['first_end' => 'A semester must last at least 30 days.']);
    $put($current, ['2027-08-01', '2027-12-20', '2028-01-05', '2029-05-31'])->assertSessionHasErrors(['second_end' => 'The 2nd semester of SY 2027-2028 must end in 2028.']);
    $put($current, ['2027-05-01', '2027-12-20', '2028-01-05', '2028-05-31'])->assertSessionHasErrors(['first_start' => 'SY 2026-2027 ends on May 31, 2027, so the 1st semester must start after that.']);
    $put($current, ['2027-08-01', '2027-12-20', '2028-01-05', '2028-06-15'])->assertSessionHasErrors(['second_end' => 'SY 2028-2029 starts on Jun 01, 2028, so the 2nd semester must end before that.']);
    $put($current, ['2027-10-01', '2027-12-20', '2028-01-05', '2028-05-31'])->assertSessionHasErrors(['first_start' => 'SY 2027-2028 has already started, so the 1st semester must start on or before today.']);
    $put($current, ['2027-x-01', '2027-12-20', '2028-01-05', '2028-05-31'])->assertSessionHasErrors(['first_start' => 'Enter a valid date.']);

    // a valid change, with a break between the semesters
    $put($current, ['2027-08-01', '2027-12-20', '2028-01-05', '2028-05-31'])->assertSessionHasNoErrors();

    // during the break the upcoming 2nd semester counts as current, so enrollment keeps working
    $this->travelTo('2027-12-28 09:00');
    expect(Semester::current()->label())->toBe('2nd Semester, SY 2027-2028');
});

it('limits activities to year levels, for all programs or specific ones', function () {
    $this->travelTo('2026-10-01 09:00'); // inside the seeded 1st semester of SY 2026-2027
    $semester = Semester::current();
    $enroll = fn (User $student, int $level) => app(EnrollmentService::class)->enroll($student, $semester, $this->program->id, $level);

    $first = User::factory()->participant()->create();
    $enroll($first, 1);
    $third = User::factory()->participant()->create();
    $enroll($third, 3);

    $slot = fn (int $days) => [
        'start_date' => now()->addDays($days)->setTime(9, 0)->format('Y-m-d\TH:i'),
        'end_date' => now()->addDays($days)->setTime(11, 0)->format('Y-m-d\TH:i'),
        ...campusPin(),
    ];

    // every program, but only 1st and 2nd year (saved sorted, without duplicates)
    $this->actingAs($this->manager)->post(route('admin.activities.store'), [
        'title' => 'Freshman Orientation', 'program_scope' => 'all', 'year_levels' => [2, 1], ...$slot(3),
    ])->assertSessionHasNoErrors();
    // BSIT, only 3rd year
    $this->actingAs($this->manager)->post(route('admin.activities.store'), [
        'title' => 'Capstone Briefing', 'program_scope' => 'specific', 'program_ids' => [$this->program->id], 'year_levels' => [3], ...$slot(4),
    ])->assertSessionHasNoErrors();
    // there is no 5th year
    $this->actingAs($this->manager)->post(route('admin.activities.store'), [
        'title' => 'Nope', 'program_scope' => 'all', 'year_levels' => [5], ...$slot(5),
    ])->assertSessionHasErrors('year_levels.0');

    $orientation = Activity::where('title', 'Freshman Orientation')->firstOrFail();
    $capstone = Activity::where('title', 'Capstone Briefing')->firstOrFail();

    expect($orientation->yearLevels())->toBe([1, 2])
        ->and($orientation->isEligibleFor($first))->toBeTrue()
        ->and($orientation->isEligibleFor($third))->toBeFalse()
        ->and($capstone->isEligibleFor($first))->toBeFalse()
        ->and($capstone->isEligibleFor($third))->toBeTrue()
        ->and(Activity::availableTo($first->fresh())->pluck('title')->all())->toContain('Freshman Orientation')->not->toContain('Capstone Briefing')
        ->and(Activity::availableTo($third->fresh())->pluck('title')->all())->toContain('Capstone Briefing')->not->toContain('Freshman Orientation');
});

it('uploads, shows, replaces and removes an activity poster and venue photo', function () {
    Storage::fake('local');
    $slot = [
        'start_date' => now()->addDays(3)->setTime(9, 0)->format('Y-m-d\TH:i'),
        'end_date' => now()->addDays(3)->setTime(11, 0)->format('Y-m-d\TH:i'),
        ...campusPin(),
    ];

    $this->actingAs($this->manager)->post(route('admin.activities.store'), [
        'title' => 'Poster Night', ...$slot,
        'poster' => UploadedFile::fake()->image('poster.jpg', 600, 800),
        'venue_photo' => UploadedFile::fake()->image('venue.png', 800, 450),
    ])->assertSessionHasNoErrors();

    $activity = Activity::where('title', 'Poster Night')->firstOrFail();
    // only the file names are saved; the files are in the activity's folder
    expect($activity->poster)->not->toContain('/');
    // the venue photo is the day's (each day can be held somewhere else)
    $venue = fn () => $activity->fresh()->days()->first()->venue_photo;
    Storage::disk('local')->assertExists([$activity->imagePath($activity->poster), $activity->imagePath($venue())]);

    // the pages get the image URLs; staff and the participants it is open to can load them
    $this->actingAs($this->participant)->get(route('participant.activities.show', $activity))
        ->assertInertia(fn (Assert $page) => $page->where('activity.poster_url', fn ($url) => str_contains($url, '/images/poster'))
            ->where('activity.venue_photo_url', fn ($url) => str_contains($url, '/images/venue')));
    $this->actingAs($this->participant)->get(route('activities.image', [$activity, 'poster']))->assertOk();
    $this->actingAs($this->manager)->get(route('activities.image', [$activity, 'venue']))->assertOk();
    $this->get(route('activities.image', [$activity, 'other']))->assertNotFound();

    // not an image
    $this->actingAs($this->manager)->post(route('admin.activities.update', $activity), [
        '_method' => 'PUT', 'title' => 'Poster Night', 'status' => 'pending', ...$slot, 'poster' => UploadedFile::fake()->create('poster.pdf', 10),
    ])->assertSessionHasErrors('poster');

    // replace the poster (the old file is deleted) and remove the venue photo
    $oldPoster = $activity->imagePath($activity->poster);
    $oldVenue = $activity->imagePath($venue());
    $this->actingAs($this->manager)->post(route('admin.activities.update', $activity), [
        '_method' => 'PUT', 'title' => 'Poster Night', 'status' => 'pending', ...$slot,
        'poster' => UploadedFile::fake()->image('new-poster.jpg', 600, 800),
        'remove_venue_photo' => 1,
    ])->assertSessionHasNoErrors();

    $activity->refresh();
    Storage::disk('local')->assertMissing([$oldPoster, $oldVenue]);
    Storage::disk('local')->assertExists($activity->imagePath($activity->poster));
    expect($venue())->toBeNull();

    // deleting the activity deletes its images
    $poster = $activity->imagePath($activity->poster);
    $this->actingAs($this->manager)->delete(route('admin.activities.destroy', $activity));
    Storage::disk('local')->assertMissing($poster);
});

it('predicts attendance with the rolling-average pipeline, counting missed activities as absences', function () {
    $this->travelTo('2026-10-01 09:00');
    $student = User::factory()->participant()->create();
    app(EnrollmentService::class)->enroll($student, Semester::current(), $this->program->id, 2);

    // oldest first: present three times, then two activities missed (no check-in at all)
    foreach (['present', 'present', 'present', null, null] as $index => $status) {
        $past = makeActivity([
            'title' => 'Week '.($index + 1), 'manager_id' => $this->manager->id, 'status' => 'completed', 'qr_code' => 'week-'.$index,
            'start_date' => now()->subDays(10 - $index), 'end_date' => now()->subDays(10 - $index)->addHour(),
        ]);
        if ($status) {
            Attendance::create(['activity_id' => $past->id, 'user_id' => $student->id, 'check_in_time' => $past->start_date, 'status' => $status]);
        }
    }

    $prediction = app(AttendancePredictionService::class)->analyzeUser($student->fresh()->load(['program', 'currentEnrollment', 'attendances']));

    expect($prediction)
        ->activities_analyzed->toBe(5)
        ->rolling_attendance->toBe(60.0)                 // (1 + 1 + 1 + 0 + 0) / 5
        ->weighted_rolling_average->toBe(40.0)           // (1·1 + 1·2 + 1·3 + 0·4 + 0·5) / 15
        ->trend->toBe('declining')                       // newer half 33% vs older half 100%
        ->trend_adjustment->toBe(-5.0)
        ->predicted_attendance->toBe(35.0)
        ->risk->toBe('high')
        ->confidence->toBe('high')
        ->consecutive_absences->toBe(2);
    expect(collect($prediction['window'])->pluck('status')->all())->toBe(['present', 'present', 'present', 'absent', 'absent']);

    // stage 8: the moving average (100 + 100 + 100 + 0 + 0) / 5 = 60% is below the 75% threshold, and declining
    expect($prediction)
        ->threshold->toBe(75.0)
        ->below_threshold->toBeTrue()
        ->flag_reason->toBe('Moving average attendance of 60% over the last 5 activities is below the 75% threshold, and participation is declining.');

    // the flag is for staff only: the student gets no alert on their dashboard or in the bell
    $this->actingAs($student)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->component('Participant/Dashboard', false)->missing('attendanceAlert'));
    $this->actingAs($student)->get(route('notifications.index'))
        ->assertInertia(fn (Assert $page) => $page->where('items', fn ($items) => ! collect($items)->contains(fn ($item) => $item['type'] === 'attendance-alert')));

    // the pages get it from the server (no ML API any more)
    $this->actingAs($this->manager)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('mlApiUrl')
            ->where('predictions', fn ($predictions) => collect($predictions)->contains(fn ($row) => $row['user_id'] === $student->id && $row['risk'] === 'high')));
    $this->actingAs($this->manager)->get(route('admin.participants.analytics', $student))
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Analytics/Participant', false)
            ->where('prediction.predicted_attendance', 35)
            ->has('predictionWindow', 5));

    expect(Route::has('admin.model.index'))->toBeFalse();

    // a student who attends is not flagged
    $regular = User::factory()->participant()->create();
    app(EnrollmentService::class)->enroll($regular, Semester::current(), $this->program->id, 2);
    foreach (Activity::where('title', 'like', 'Week %')->get() as $past) {
        Attendance::create(['activity_id' => $past->id, 'user_id' => $regular->id, 'check_in_time' => $past->start_date, 'status' => 'present']);
    }
    expect(app(AttendancePredictionService::class)->analyzeUser($regular->fresh()->load(['program', 'currentEnrollment', 'attendances'])))
        ->below_threshold->toBeFalse()
        ->flag_reason->toBeNull();
});

it('shows students every activity they attended in their attendance history', function () {
    foreach (range(1, 12) as $index) {
        $past = makeActivity([
            'title' => 'Event '.$index, 'manager_id' => $this->manager->id, 'status' => 'completed', 'qr_code' => 'event-'.$index,
            'start_date' => now()->subDays(20 - $index), 'end_date' => now()->subDays(20 - $index)->addHour(),
        ]);
        Attendance::create(['activity_id' => $past->id, 'user_id' => $this->participant->id, 'check_in_time' => $past->start_date, 'status' => 'present']);
    }

    // all 12 (no longer only the latest 10), newest first
    $this->actingAs($this->participant)->get(route('participant.history'))
        ->assertInertia(fn (Assert $page) => $page->component('Participant/History', false)
            ->has('history', 12)
            ->where('history.0.title', 'Event 12'));
});

it('validates the report and user filters with form requests and shapes the rows with resources', function () {
    Attendance::create(['activity_id' => $this->activity->id, 'user_id' => $this->participant->id, 'check_in_time' => now(), 'status' => 'present', 'verification_method' => 'geofence']);

    // filtered attendance report: AttendanceReportRequest + AttendanceReportResource
    $this->actingAs($this->manager)->get(route('admin.reports.attendance', ['status' => 'present', 'method' => 'geofence', 'program_id' => $this->program->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Reports/Attendance', false)
            ->has('attendances', 1)
            ->where('attendances.0.participant', $this->participant->name)
            ->where('attendances.0.program', 'BSIT')
            ->where('attendances.0.status', 'present')
            ->where('filters', ['program_id' => (string) $this->program->id, 'status' => 'present', 'method' => 'geofence']));

    // bad filters are rejected, not silently ignored
    $this->actingAs($this->manager)->from(route('admin.reports.attendance'))
        ->get(route('admin.reports.attendance', ['status' => 'sleeping', 'date_from' => '2026-12-01', 'date_to' => '2026-11-01']))
        ->assertRedirect(route('admin.reports.attendance'))
        ->assertSessionHasErrors(['status', 'date_to']);
    $this->actingAs($this->manager)->from(route('admin.reports.activities'))
        ->get(route('admin.reports.activities', ['status' => 'unknown']))->assertSessionHasErrors('status');
    $this->actingAs($this->admin)->from(route('admin.users.index'))
        ->get(route('admin.users.index', ['role' => 'Wizard']))->assertSessionHasErrors('role');

    // activities report (ActivityReportResource) and the users list filtered by role (UserResource)
    $this->actingAs($this->manager)->get(route('admin.reports.activities', ['status' => 'active']))
        ->assertInertia(fn (Assert $page) => $page->has('activities', 1)->where('activities.0.title', 'Orientation')->where('activities.0.attendances_count', 1));
    $this->actingAs($this->admin)->get(route('admin.users.index', ['role' => 'Participant']))
        ->assertInertia(fn (Assert $page) => $page->where('users', fn ($users) => collect($users)->isNotEmpty()
            && collect($users)->every(fn ($user) => collect($user['roles'])->pluck('name')->contains('Participant'))));

    // enrollment and semester dates go through their requests too
    $this->actingAs($this->admin)->post(route('admin.users.enrollments.store', $this->participant), ['year_level' => 9])
        ->assertSessionHasErrors(['semester_id', 'program_id', 'year_level', 'status']);
});

it('never sends the activity QR code to students', function () {
    $pages = [
        route('dashboard') => 'activities',
        route('participant.activities.index') => 'activities',
        route('participant.scanner') => 'activities',
    ];

    foreach ($pages as $url => $prop) {
        $this->actingAs($this->participant)->get($url)
            ->assertInertia(fn (Assert $page) => $page->where($prop, fn ($activities) => collect($activities)->isNotEmpty()
                && collect($activities)->every(fn ($activity) => ! array_key_exists('qr_code', $activity))));
    }

    $this->actingAs($this->participant)->get(route('participant.activities.show', $this->activity))
        ->assertInertia(fn (Assert $page) => $page->component('Participant/Activity', false)
            ->missing('activity.qr_code')
            ->missing('activity.schedule.0.qr_code')
            ->missing('activity.qr_generated'));

    // staff still get it (their QR card)
    $this->actingAs($this->manager)->get(route('admin.activities.show', $this->activity))
        ->assertInertia(fn (Assert $page) => $page->where('activity.qr_code', 'abc123'));
});

it('accepts a rough location when even its worst case is inside the activity area', function () {
    $activity = makeActivity([
        'title' => 'Big Area', 'manager_id' => $this->manager->id, 'status' => 'active', 'qr_code' => 'big-area',
        'start_date' => now()->subMinutes(5), 'end_date' => now()->addHours(2),
        'latitude' => 6.9200, 'longitude' => 122.0700, 'geofence_radius' => 5000,
    ]);
    $url = route('activities.attendance.scan', $activity);
    $scan = ['source' => 'qr', 'qr_code' => 'big-area', 'preflight' => 1];
    $north = fn (float $meters) => 6.9200 + $meters / 111320; // that many metres north of the venue

    // 2.0 km away with ±279 m (the laptop reading): at most 2.28 km away, so certainly inside 5 km
    $this->actingAs($this->participant)->postJson($url, [...$scan, 'latitude' => $north(2000), 'longitude' => 122.0700, 'accuracy' => 279])
        ->assertOk()->assertJson(['preflight' => true]);

    // 4.9 km away with ±279 m could be on either side: too rough to decide
    $this->actingAs($this->participant)->postJson($url, [...$scan, 'latitude' => $north(4900), 'longitude' => 122.0700, 'accuracy' => 279])
        ->assertStatus(422)->assertJsonFragment(['message' => 'Your location accuracy is too low to confirm you are at the activity. Move to an area with a clearer signal and try again.']);

    // a precise reading outside is still refused
    $this->actingAs($this->participant)->postJson($url, [...$scan, 'latitude' => $north(6000), 'longitude' => 122.0700, 'accuracy' => 20])
        ->assertStatus(422)->assertJsonFragment(['message' => 'You are outside the attendance area. Please move closer to the activity location and try again.']);
});

it('lets users delete their notifications, one or all, without affecting anyone else', function () {
    // the orientation started 10 minutes ago: the participant timed in, which notifies the manager and the admin
    foreach (range(1, 3) as $index) {
        $student = User::factory()->participant()->create();
        $student->setProgram($this->program->id);
        Attendance::create(['activity_id' => $this->activity->id, 'user_id' => $student->id, 'check_in_time' => now()->subMinutes($index), 'status' => 'present']);
    }

    $ids = fn (User $user) => collect($this->actingAs($user)->get(route('notifications.index'))->viewData('page')['props']['items'])->pluck('id');
    $mine = $ids($this->manager);
    expect($mine)->toHaveCount(3);

    // one (an API call: JSON with what was deleted and the bell's refreshed list)
    $this->actingAs($this->manager)->deleteJson(route('notifications.destroy', $mine[0]))
        ->assertOk()
        ->assertJson(['message' => 'Notification deleted.', 'deleted' => [$mine[0]]])
        ->assertJsonCount(2, 'notifications');
    expect($ids($this->manager))->toHaveCount(2)->not->toContain($mine[0]);

    // someone else's (or a made-up) notification cannot be deleted
    $this->actingAs($this->manager)->deleteJson(route('notifications.destroy', 'attendance-999999-in'))->assertNotFound();

    // the admin still has all of them
    expect($ids($this->admin)->intersect($mine))->toHaveCount(3);

    // all
    $this->actingAs($this->manager)->deleteJson(route('notifications.clear'))
        ->assertOk()
        ->assertJson(['message' => '2 notifications deleted.', 'notifications' => []]);
    expect($ids($this->manager))->toBeEmpty();

    // and the bell (shared on every page) leaves them out too
    $this->actingAs($this->manager)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('notifications', []));
});

it('limits how often requests can be sent', function () {
    $this->freezeTime(); // the waits below are exact
    $scan = route('activities.attendance.scan', $this->activity);

    // the check-in (ScanAttendanceRequest): 10 a minute, then a JSON 429 that says how long to wait
    foreach (range(1, 10) as $attempt) {
        $this->actingAs($this->participant)->postJson($scan, ['source' => 'qr', 'qr_code' => 'abc123', 'preflight' => 1, ...atCampus()])->assertOk();
    }
    $this->actingAs($this->participant)->postJson($scan, ['source' => 'qr', 'qr_code' => 'abc123', 'preflight' => 1, ...atCampus()])
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJson(['message' => 'Too many requests. Please wait 1 minute and try again.']);

    // another user has their own count
    $other = User::factory()->participant()->create();
    $other->setProgram($this->program->id);
    $this->actingAs($other)->postJson($scan, ['source' => 'qr', 'qr_code' => 'abc123', 'preflight' => 1, ...atCampus()])->assertOk();

    // any other submit (the web group's backstop): 60 a minute, then a 429 that says how long to wait
    foreach (range(1, 60) as $attempt) {
        $this->actingAs($this->manager)->deleteJson(route('notifications.clear'))->assertOk();
    }
    $this->actingAs($this->manager)->deleteJson(route('notifications.clear'))
        ->assertStatus(429)
        ->assertJson(['message' => 'Too many requests. Please wait 1 minute and try again.']);

    // page views are never counted
    $this->actingAs($this->manager)->get(route('notifications.index'))->assertOk();

    // each request class has its own window: 5 user imports in 10 minutes (ImportUsersRequest)
    foreach (range(1, 5) as $attempt) {
        $this->actingAs($this->admin)->from(route('admin.users.index'))->post(route('admin.users.import'), [])->assertSessionHasErrors();
    }
    $this->actingAs($this->admin)->from(route('admin.users.index'))->post(route('admin.users.import'), [])
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'Please wait 10 minutes'));

    // the report page is not limited, its CSV export is (AttendanceReportRequest)
    foreach (range(1, 12) as $attempt) {
        $this->actingAs($this->manager)->get(route('admin.reports.attendance'))->assertOk();
    }
    foreach (range(1, 10) as $attempt) {
        $this->actingAs($this->manager)->get(route('admin.reports.attendance.export'))->assertOk();
    }
    $this->actingAs($this->manager)->getJson(route('admin.reports.attendance.export'))->assertStatus(429);
});

it('puts encrypted activity ids in page addresses, for staff and students', function () {
    $key = $this->activity->getRouteKey();
    expect($key)->not->toContain((string) $this->activity->id)->toMatch('/^[A-Za-z0-9_-]{22}$/');
    expect(route('admin.activities.show', $this->activity))->toEndWith('/admin/activities/'.$key);
    expect(route('participant.activities.show', $this->activity))->toEndWith('/participant/activities/'.$key);

    // the encrypted address opens the page; the plain number or a changed key is "not found"
    $this->actingAs($this->manager)->get('/admin/activities/'.$key)->assertOk();
    $this->actingAs($this->manager)->get('/admin/activities/'.$this->activity->id)->assertNotFound();
    $this->actingAs($this->manager)->get('/admin/activities/'.substr($key, 0, -3).'abc')->assertNotFound();
    $this->actingAs($this->participant)->get('/participant/activities/'.$key)->assertOk();
    $this->actingAs($this->participant)->get('/participant/activities/'.$this->activity->id)->assertNotFound();

    // the pages build their links from the activity's id, which is the encrypted key
    $this->actingAs($this->participant)->get(route('participant.activities.index'))
        ->assertInertia(fn (Assert $page) => $page->where('activities', fn ($activities) => collect($activities)->contains('id', $key)
            && collect($activities)->every(fn ($activity) => ! is_int($activity['id']))));
});

it('shows students their profile and lets them change only their profile picture', function () {
    Storage::fake('local');

    $this->actingAs($this->participant)->get(route('profile.show'))
        ->assertInertia(fn (Assert $page) => $page->component('Profile/Show', false)
            ->where('profile.name', $this->participant->name)
            ->where('profile.email', $this->participant->email)
            ->where('profile.avatar_url', null));

    // their details are not edited here any more
    $this->actingAs($this->participant)->patch('/profile', ['name' => 'Changed', 'email' => 'changed@campustrack.test'])->assertStatus(405);
    expect($this->participant->fresh()->name)->not->toBe('Changed');

    // the picture: an API call, stored privately, shown everywhere (auth.user) and served to signed-in users
    $url = $this->actingAs($this->participant)->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('me.jpg', 400, 400)], ['Accept' => 'application/json'])
        ->assertOk()->assertJson(['message' => 'Profile picture updated.'])->json('avatar_url');
    $participant = $this->participant->fresh();
    expect($participant->avatar)->not->toContain('/');
    $path = $participant->avatarPath();
    Storage::disk('local')->assertExists($path);
    $this->actingAs($this->participant)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('auth.user.avatar_url', $url));
    $this->actingAs($this->manager)->get($url)->assertOk();
    auth()->logout();
    $this->get($url)->assertRedirect(route('login'));

    // not an image
    $this->actingAs($this->participant)->postJson(route('profile.photo.update'), ['photo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
        ->assertStatus(422)->assertJsonValidationErrors('photo');

    // removed: the file is deleted
    $this->actingAs($this->participant)->deleteJson(route('profile.photo.destroy'))->assertOk()->assertJson(['avatar_url' => null]);
    Storage::disk('local')->assertMissing($path);
    expect($this->participant->fresh()->avatar)->toBeNull();
});

it('deletes an activity with no attendance, and archives one that has attendance records', function () {
    // no linked data: deleted
    $empty = makeActivity(['title' => 'Empty Event', 'manager_id' => $this->manager->id, 'status' => 'pending', 'qr_code' => 'empty', 'start_date' => now()->addDay(), 'end_date' => now()->addDay()->addHour()]);
    $this->actingAs($this->manager)->deleteJson(route('admin.activities.destroy', $empty))->assertOk()->assertJson(['archived' => false]);
    expect(Activity::find($empty->id))->toBeNull();

    // attendance linked: archived, the records kept
    Attendance::create(['activity_id' => $this->activity->id, 'user_id' => $this->participant->id, 'check_in_time' => now(), 'status' => 'present']);
    $this->actingAs($this->manager)->deleteJson(route('admin.activities.destroy', $this->activity))
        ->assertOk()->assertJson(['archived' => true])->assertJsonPath('message', fn (string $message) => str_contains($message, 'archived'));
    expect($this->activity->fresh()->isArchived())->toBeTrue()
        ->and(Attendance::where('activity_id', $this->activity->id)->count())->toBe(1);

    // staff: out of the list, in the Archived tab
    $key = $this->activity->getRouteKey();
    $this->actingAs($this->manager)->get(route('admin.activities.index'))
        ->assertInertia(fn (Assert $page) => $page->where('view', 'active')->where('archivedCount', 1)->where('activities', fn ($rows) => ! collect($rows)->contains('id', $key)));
    $this->actingAs($this->manager)->get(route('admin.activities.index', ['view' => 'archived']))
        ->assertInertia(fn (Assert $page) => $page->where('view', 'archived')->where('activities', fn ($rows) => collect($rows)->contains('id', $key)));

    // students: not listed, not opened, no check-in
    $this->actingAs($this->participant)->get(route('participant.activities.index'))
        ->assertInertia(fn (Assert $page) => $page->where('activities', fn ($rows) => ! collect($rows)->contains('id', $key)));
    $this->actingAs($this->participant)->get(route('participant.activities.show', $this->activity))->assertNotFound();
    $this->actingAs($this->participant)->postJson(route('activities.attendance.scan', $this->activity), ['source' => 'qr', 'qr_code' => 'abc123', 'preflight' => 1, ...atCampus()])
        ->assertStatus(422)->assertJson(['message' => 'This activity is archived and no longer takes attendance.']);
    // ...but the attendance stays in their history
    $this->actingAs($this->participant)->get(route('participant.history'))->assertInertia(fn (Assert $page) => $page->has('history', 1));

    // restored: back in the lists
    $this->actingAs($this->manager)->postJson(route('admin.activities.restore', $this->activity))->assertOk();
    expect($this->activity->fresh()->isArchived())->toBeFalse();
    $this->actingAs($this->participant)->get(route('participant.activities.show', $this->activity))->assertOk();
});

it('turns user accounts on and off with a switch, and hides the signed-in admin from the list', function () {
    // the list leaves out the signed-in administrator, and shows each account's status
    $this->actingAs($this->admin)->get(route('admin.users.index'))
        ->assertInertia(fn (Assert $page) => $page->where('users', fn ($users) => ! collect($users)->contains('id', $this->admin->id)
            && collect($users)->firstWhere('id', $this->participant->id)['is_active'] === true));

    // off: the account cannot sign in, and is signed out if it was signed in
    $this->actingAs($this->admin)->patchJson(route('admin.users.active', $this->participant), ['active' => false])
        ->assertOk()->assertJson(['is_active' => false]);
    // (the account as a request loads it: fresh from the database)
    $this->actingAs($this->participant->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
    $this->post(route('login'), ['email' => $this->participant->email, 'password' => 'Password123!'])
        ->assertSessionHasErrors(['email' => 'This account is deactivated. Contact the administrator.']);
    $this->assertGuest();

    // on again: signs in
    $this->actingAs($this->admin)->patchJson(route('admin.users.active', $this->participant), ['active' => true])->assertOk()->assertJson(['is_active' => true]);
    auth()->logout();
    $this->post(route('login'), ['email' => $this->participant->email, 'password' => 'Password123!'])->assertRedirect();
    $this->assertAuthenticatedAs($this->participant);

    // not one's own account, not by non-administrators, and the value must be a yes / no
    $this->actingAs($this->admin)->patchJson(route('admin.users.active', $this->admin), ['active' => false])->assertStatus(422);
    $this->actingAs($this->admin)->patchJson(route('admin.users.active', $this->participant), ['active' => 'maybe'])->assertStatus(422);
    $this->actingAs($this->manager)->patchJson(route('admin.users.active', $this->participant), ['active' => false])->assertForbidden();
});

it('deletes only accounts with nothing linked to them', function () {
    $fresh = User::factory()->participant()->create();
    Attendance::create(['activity_id' => $this->activity->id, 'user_id' => $this->participant->id, 'check_in_time' => now(), 'status' => 'present']);

    // the list says which accounts can be deleted: attendance or organized activities keep an account
    $this->actingAs($this->admin)->get(route('admin.users.index'))
        ->assertInertia(fn (Assert $page) => $page->where('users', fn ($users) => collect($users)->firstWhere('id', $fresh->id)['deletable'] === true
            && collect($users)->firstWhere('id', $this->participant->id)['deletable'] === false
            && collect($users)->firstWhere('id', $this->manager->id)['deletable'] === false));

    // linked: refused (deactivate instead)
    $this->actingAs($this->admin)->delete(route('admin.users.destroy', $this->participant))
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'Deactivate it instead'));
    expect(User::find($this->participant->id))->not->toBeNull();

    // nothing linked: deleted
    $this->actingAs($this->admin)->delete(route('admin.users.destroy', $fresh))->assertRedirect(route('admin.users.index'));
    expect(User::find($fresh->id))->toBeNull();
});
