<?php

use App\Http\Requests\Auth\LoginRequest;
use App\Models\Activity;
use App\Models\ActivityLog;
use App\Models\Program;
use App\Models\User;
use App\Services\BackupService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The administrator's side: programs (archived when in use), the users' activity log and the system dashboard.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    $this->admin = User::where('email', 'admin@campustrack.test')->first();
    $this->organizer = User::where('email', 'organizer@campustrack.test')->first();
});

it('deletes a program nothing uses and archives one in use', function () {
    $unused = Program::create(['program_name' => 'Unused Program', 'abbreviation' => 'UNUSED']);
    $used = Program::create(['program_name' => 'Used Program', 'abbreviation' => 'USED']);
    User::factory()->student()->create()->setProgram($used->id);

    $this->actingAs($this->admin)->get(route('programs.index'))
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Programs/Index', false)
            ->where('programs', fn ($programs) => collect($programs)->firstWhere('abbreviation', 'UNUSED')['deletable'] === true
                && collect($programs)->firstWhere('abbreviation', 'USED')['deletable'] === false));

    $this->actingAs($this->admin)->deleteJson(route('programs.destroy', $unused))->assertOk()->assertJson(['archived' => false]);
    expect(Program::find($unused->id))->toBeNull();

    $this->actingAs($this->admin)->deleteJson(route('programs.destroy', $used))->assertOk()->assertJson(['archived' => true]);
    expect($used->fresh()->isArchived())->toBeTrue();

    // archived: on its own tab, and no longer offered for new activities
    $this->actingAs($this->admin)->get(route('programs.index'))
        ->assertInertia(fn (Assert $page) => $page->missing('archivedCount')
            ->where('programs', fn ($programs) => ! collect($programs)->contains('abbreviation', 'USED')));
    $this->actingAs($this->admin)->get(route('programs.index', ['view' => 'archived']))
        ->assertInertia(fn (Assert $page) => $page->where('view', 'archived')->has('programs', 1)->where('programs.0.abbreviation', 'USED'));
    $series = Activity::create(['title' => 'Fair', 'organizer_id' => $this->organizer->id]);
    $this->actingAs($this->organizer)->get(route('activities.series.show', $series))
        ->assertInertia(fn (Assert $page) => $page->where('programs', fn ($programs) => ! collect($programs)->contains('abbreviation', 'USED')));

    // restored
    $this->actingAs($this->admin)->postJson(route('programs.restore', $used))->assertOk();
    expect($used->fresh()->isArchived())->toBeFalse();
});

it('logs the changes users make, with who, what and the result', function () {
    $program = Program::create(['program_name' => 'Logged Program', 'abbreviation' => 'LOG']);

    $this->actingAs($this->admin)->putJson(route('programs.update', $program), ['program_name' => 'Logged Program 2', 'abbreviation' => 'LOG'])->assertOk();

    $entry = ActivityLog::where('action', 'programs.update')->latest('id')->first();
    expect($entry)->not->toBeNull()
        ->and($entry->user_id)->toBe($this->admin->id)
        ->and($entry->category)->toBe('programs')
        ->and($entry->subject_id)->toBe($program->id);

    // refused (invalid) requests change nothing, so they are not logged
    $before = ActivityLog::count();
    $this->actingAs($this->admin)->putJson(route('programs.update', $program), ['program_name' => '', 'abbreviation' => ''])->assertUnprocessable();
    expect(ActivityLog::count())->toBe($before);
});

it('logs sign-ins, failed sign-ins and refused (deactivated) accounts', function () {
    $this->post(route('login'), ['email' => 'admin@campustrack.test', 'password' => 'wrong-password'])->assertSessionHasErrors('email');
    expect(ActivityLog::where('action', 'login.failed')->count())->toBe(1);

    $this->post(route('login'), ['email' => 'admin@campustrack.test', 'password' => 'Password123!']);
    $this->assertAuthenticatedAs($this->admin);
    expect(ActivityLog::where('action', 'login')->where('user_id', $this->admin->id)->count())->toBe(1);
    // once, as a sign-in: the sign-in request itself is not logged again as a change
    expect(ActivityLog::where('user_id', $this->admin->id)->where('category', '!=', 'auth')->count())->toBe(0);
    auth()->logout();

    $this->organizer->forceFill(['activate' => false])->save();
    $this->post(route('login'), ['email' => 'organizer@campustrack.test', 'password' => 'Password123!'])->assertSessionHasErrors('email');
    $this->assertGuest();
    expect(ActivityLog::where('action', 'login.refused')->where('user_id', $this->organizer->id)->count())->toBe(1)
        ->and(ActivityLog::where('action', 'login')->where('user_id', $this->organizer->id)->count())->toBe(0);

    // the admin sees them on the dashboard, but single failures are not notified
    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Dashboard', false)
            ->where('stats.failed_sign_ins_today', 2)
            ->has('failedSignIns', 2)
            ->missing('analyses'));
    $this->actingAs($this->admin)->get(route('notifications.index'))
        ->assertInertia(fn (Assert $page) => $page->where('items', fn ($items) => collect($items)->where('type', 'security')->count() === 0));
});

it('notifies the administrator only when failed sign-ins reach the limit', function () {
    $wrong = fn () => $this->post(route('login'), ['email' => 'organizer@campustrack.test', 'password' => 'wrong-password'])->assertSessionHasErrors('email');
    $securityAlerts = fn () => $this->actingAs($this->admin)->get(route('notifications.index'))
        ->assertInertia(fn (Assert $page) => $page->where('items', fn ($items) => collect($items)->where('type', 'security')->count() === $this->expected));

    foreach (range(1, LoginRequest::MAX_ATTEMPTS - 1) as $attempt) {
        $wrong();
    }
    expect(ActivityLog::where('action', 'login.locked')->count())->toBe(0);
    $this->expected = 0;
    $securityAlerts();
    auth()->logout();

    // the attempt that reaches the limit, then one while locked: a single alert
    $wrong();
    $wrong();
    expect(ActivityLog::where('action', 'login.locked')->count())->toBe(1)
        ->and(ActivityLog::where('action', 'login.locked')->value('user_id'))->toBe($this->organizer->id);
    $this->expected = 1;
    $securityAlerts();
});

it('locks sign-in: an account for 5 minutes after 5 wrong passwords, a device after 20, and floods at 10 a minute', function () {
    // the sign-in page is an Inertia form: a refused sign-in goes back with its errors
    $try = fn (string $email, string $password = 'wrong-password') => $this->post(route('login.store'), ['email' => $email, 'password' => $password]);

    // 5 wrong passwords, then the account is locked (even the right password), for 5 minutes
    foreach (range(1, LoginRequest::MAX_ATTEMPTS) as $attempt) {
        $try('organizer@campustrack.test')->assertSessionHasErrors('email');
    }
    $try('organizer@campustrack.test', 'Password123!')
        ->assertSessionHasErrors(['email' => 'Too many failed sign-in attempts. Please try again in 5 minutes.'])
        ->assertSessionHasErrors('retry_after');
    expect((int) session('errors')->first('retry_after'))->toBeGreaterThan(240)->toBeLessThanOrEqual(300);
    $this->assertGuest();
    $this->travel(2)->minutes();
    $try('organizer@campustrack.test', 'Password123!')->assertSessionHasErrors('retry_after');
    $this->travel(4)->minutes();
    $try('organizer@campustrack.test', 'Password123!')->assertSessionHasNoErrors()->assertOk();
    auth()->logout();

    // a device trying many accounts: 20 wrong sign-ins with any email lock it (15 minutes; the 5 above count too),
    // spread out so the 10-a-minute request limit is not what stops it
    foreach (range(1, LoginRequest::MAX_IP_ATTEMPTS - LoginRequest::MAX_ATTEMPTS) as $attempt) {
        if ($attempt % 8 === 0) {
            $this->travel(61)->seconds();
        }
        $try("nobody{$attempt}@example.com")->assertSessionHasErrors('email');
    }
    $this->travel(61)->seconds();
    $try('admin@campustrack.test', 'Password123!')->assertSessionHasErrors('retry_after');
    expect(session('errors')->first('email'))->toStartWith('Too many failed sign-in attempts. Please try again in')->toEndWith('minutes.');
    $this->assertGuest();
});

it('limits sign-in requests to 10 a minute per device', function () {
    foreach (range(1, 10) as $attempt) {
        $this->post(route('login.store'), ['email' => "someone{$attempt}@example.com", 'password' => 'x'])->assertSessionHasErrors('email');
    }
    $this->post(route('login.store'), ['email' => 'someone11@example.com', 'password' => 'x'])
        ->assertStatus(302)
        ->assertSessionHas('error', fn ($message) => str_starts_with($message, 'Too many requests.'));
});

it('backs up the database for administrators: made, listed, downloaded and deleted', function () {
    $this->actingAs($this->organizer)->postJson(route('admin.backups.store'))->assertForbidden();

    $name = $this->actingAs($this->admin)->postJson(route('admin.backups.store'), ['files' => 0])->assertOk()->json('name');
    expect(BackupService::validName($name))->toBeTrue();
    $path = app(BackupService::class)->path($name);

    try {
        // a zip with the database (every table, structure and rows) and what it holds
        $zip = new ZipArchive;
        expect($zip->open($path))->toBeTrue();
        $sql = $zip->getFromName('database.sql');
        expect($sql)->toContain('CREATE TABLE `users`')->toContain('INSERT INTO `users`')->toContain('admin@campustrack.test')
            ->and(json_decode($zip->getFromName('backup.json'), true))->toMatchArray(['files' => 0, 'created_by' => $this->admin->name]);
        $zip->close();

        $this->actingAs($this->admin)->get(route('admin.backups.index'))
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Backups/Index', false)->where('backups.0.name', $name)->where('backups.0.contents', 'Database'));
        $this->actingAs($this->admin)->get(route('admin.backups.download', $name))->assertOk()->assertDownload($name);

        // only backup names: no other files or paths
        $this->actingAs($this->admin)->get(route('admin.backups.download', '..env'))->assertNotFound();
        $this->actingAs($this->organizer)->get(route('admin.backups.download', $name))->assertForbidden();

        $this->actingAs($this->admin)->deleteJson(route('admin.backups.destroy', $name))->assertOk();
        expect(file_exists($path))->toBeFalse();
    } finally {
        @unlink($path);
    }
});

it('shows the activity log to administrators only, with validated filters', function () {
    ActivityLog::create(['user_id' => $this->organizer->id, 'category' => 'activities', 'action' => 'activities.store', 'description' => 'Created activity "Fair"']);
    ActivityLog::create(['user_id' => $this->admin->id, 'category' => 'users', 'action' => 'admin.users.store', 'description' => 'Created user Ana']);

    $this->actingAs($this->admin)->get(route('admin.activity-logs.index', ['category' => 'activities']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/ActivityLogs/Index', false)
            ->has('entries', 1)
            ->where('entries.0.description', 'Created activity "Fair"')
            ->where('entries.0.user.name', $this->organizer->name)
            ->where('filters', ['category' => 'activities']));

    $this->actingAs($this->admin)->get(route('admin.activity-logs.index', ['search' => 'Created user']))
        ->assertInertia(fn (Assert $page) => $page->has('entries', 1)->where('entries.0.category', 'users'));

    $this->actingAs($this->admin)->from(route('admin.activity-logs.index'))
        ->get(route('admin.activity-logs.index', ['category' => 'wizardry', 'date_from' => '2026-12-02', 'date_to' => '2026-12-01']))
        ->assertSessionHasErrors(['category', 'date_to']);

    $this->actingAs($this->organizer)->get(route('admin.activity-logs.index'))->assertForbidden();
});

it('narrows the users list to active or deactivated accounts (the dashboard cards)', function () {
    $this->organizer->forceFill(['activate' => false])->save();

    $this->actingAs($this->admin)->get(route('admin.users.index', ['status' => 'inactive']))
        ->assertInertia(fn (Assert $page) => $page->where('filters', ['status' => 'inactive'])
            ->where('users', fn ($users) => collect($users)->pluck('id')->all() === [$this->organizer->id]));
    $this->actingAs($this->admin)->get(route('admin.users.index', ['status' => 'active']))
        ->assertInertia(fn (Assert $page) => $page->where('users', fn ($users) => collect($users)->isNotEmpty() && collect($users)->every(fn ($user) => $user['activate'])));
    $this->actingAs($this->admin)->from(route('admin.users.index'))->get(route('admin.users.index', ['status' => 'sleeping']))->assertSessionHasErrors('status');
});

it('shows a program to administrators and activity organizers, and lets only administrators change it', function () {
    $program = Program::where('abbreviation', 'BSIT')->firstOrFail();

    $this->actingAs($this->admin)->get(route('programs.show', $program))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Programs/Show', false)
            ->where('program.abbreviation', 'BSIT')->where('canManage', true)
            ->missing('stats')->has('yearLevels', 5)->has('students')->has('programHead')
            // no Activities nor Analytics tab for administrators (system administrators)
            ->where('activities', null)->where('analytics', null));

    // activity organizers: the list and the view, without the changes
    $this->actingAs($this->organizer)->get(route('programs.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Programs/Index', false)->where('canManage', false));
    // no archived tab for them: the programs in use only
    $this->actingAs($this->organizer)->get(route('programs.index', ['view' => 'archived']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('view', 'active'));
    $this->actingAs($this->organizer)->get(route('programs.show', $program))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false)->has('students')
        ->has('activities')
            // its Analytics tab: this program only
        ->has('analytics.summary')->has('analytics.analyses')->has('analytics.yearLevelRolling')
        ->where('analytics.programRolling', fn ($groups) => collect($groups)->pluck('label')->every(fn ($label) => $label === 'BSIT')));

    $this->actingAs($this->organizer)->get(route('programs.create'))->assertForbidden();
    $this->actingAs($this->organizer)->postJson(route('programs.store'), ['program_name' => 'New', 'abbreviation' => 'NEW'])->assertForbidden();
    $this->actingAs($this->organizer)->putJson(route('programs.update', $program), ['program_name' => 'X', 'abbreviation' => 'X'])->assertForbidden();
    $this->actingAs($this->organizer)->deleteJson(route('programs.destroy', $program))->assertForbidden();
    $this->actingAs($this->organizer)->postJson(route('programs.restore', $program))->assertForbidden();
    expect($program->fresh()->program_name)->not->toBe('X');

    // students and program heads: no programs pages
    $student = User::where('email', 'participant@campustrack.test')->first();
    $this->actingAs($student)->get(route('programs.index'))->assertForbidden();
    $this->actingAs($student)->get(route('programs.show', $program))->assertForbidden();
});

it('has no account page for the administrator and the activity organizer (one of each), only for the others', function () {
    $head = User::where('email', 'programhead@campustrack.test')->first();

    $this->actingAs($this->admin)->get(route('admin.users.show', $this->admin))->assertNotFound();
    $this->actingAs($this->admin)->get(route('admin.users.show', $this->organizer))->assertNotFound();
    $this->actingAs($this->admin)->get(route('admin.users.show', $head))->assertOk();

    // the users list says which rows have a page (View)
    $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk();
    expect($this->organizer->hasAccountPage())->toBeFalse()
        ->and($this->admin->hasAccountPage())->toBeFalse()
        ->and($head->hasAccountPage())->toBeTrue();
});

it('keeps the name and the ID number when an account is edited', function () {
    $student = User::where('email', 'participant@campustrack.test')->first();
    $before = ['name' => $student->name, 'id_number' => $student->id_number];

    $this->actingAs($this->admin)->get(route('admin.users.edit', $student))
        ->assertInertia(fn (Assert $page) => $page->where('user.id_number', $before['id_number']));

    $this->actingAs($this->admin)->put(route('admin.users.update', $student), [
        'first_name' => 'Changed', 'last_name' => 'Name', 'id_number' => 'X-0000',
        'email' => 'student-new@campustrack.test', 'role' => 'Student',
        'program_id' => $student->program_id, 'year_level' => 1,
    ])->assertSessionHasNoErrors();

    // a student already: no program needed here (it is changed with Add Enrollment); made a student here: one is chosen
    $this->put(route('admin.users.update', $student), ['email' => 'student-new@campustrack.test', 'role' => 'Student'])->assertSessionHasNoErrors();
    $organizer = User::where('email', 'organizer@campustrack.test')->first();
    $this->put(route('admin.users.update', $organizer), ['email' => $organizer->email, 'role' => 'Student'])
        ->assertSessionHasErrors(['program_id' => 'Choose the program of this student.']);

    $fresh = $student->fresh();
    expect($fresh->name)->toBe($before['name'])
        ->and($fresh->id_number)->toBe($before['id_number'])
        ->and($fresh->email)->toBe('student-new@campustrack.test');
});

it('does not log the live updates connecting (the browser does it on every page)', function () {
    $count = DB::table('activity_logs')->count();
    $this->actingAs($this->admin)->post('/broadcasting/auth', ['channel_name' => 'private-test', 'socket_id' => '1.1'])->assertSuccessful();
    expect(DB::table('activity_logs')->count())->toBe($count);
});

it('lets administrators change their own email and password on Account Settings', function () {
    $this->actingAs($this->admin)->get(route('admin.account.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Account/Show')->where('account', ['email' => 'admin@campustrack.test']));

    // the email: a valid one not taken by another account
    $this->from(route('admin.account.show'))->put(route('admin.account.update'), ['email' => 'organizer@campustrack.test'])->assertSessionHasErrors('email');
    $this->from(route('admin.account.show'))->put(route('admin.account.update'), ['email' => 'head.admin@campustrack.test'])
        ->assertRedirect(route('admin.account.show'))
        ->assertSessionHas('success', 'Your email is saved.');
    expect($this->admin->fresh()->email)->toBe('head.admin@campustrack.test');

    // the password: the current one first, then a new one (twice)
    $change = fn (array $data) => $this->from(route('admin.account.show'))->put(route('admin.account.password'), $data);
    $change(['current_password' => 'wrong', 'password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!'])
        ->assertSessionHasErrors(['current_password' => 'The current password is not correct.']);
    $change(['current_password' => 'Password123!', 'password' => 'Password123!', 'password_confirmation' => 'Password123!'])
        ->assertSessionHasErrors(['password' => 'Choose a new password, not the current one.']);
    $change(['current_password' => 'Password123!', 'password' => 'NewPassword123!', 'password_confirmation' => 'Different123!'])->assertSessionHasErrors('password');
    $change(['current_password' => 'Password123!', 'password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Your password is changed.');
    expect(Hash::check('NewPassword123!', $this->admin->fresh()->password))->toBeTrue();
    $this->assertAuthenticatedAs($this->admin);

    // only administrators
    $this->actingAs($this->organizer)->get(route('admin.account.show'))->assertForbidden();
    $this->actingAs($this->organizer)->put(route('admin.account.update'), ['email' => 'x@campustrack.test'])->assertForbidden();
});

it('resets a password to "{ID number}-{LAST NAME}", and the user changes only the password at the next sign-in', function () {
    $student = User::where('email', 'participant@campustrack.test')->first();
    $student->forceFill(['already_updated_profile' => true, 'already_updated_password' => true])->save();
    $student->profile->update(['last_name' => 'Dela Cruz']);
    $expected = $student->id_number.'-DELACRUZ';

    $this->actingAs($this->admin)->from(route('admin.users.edit', $student))->post(route('admin.users.reset-password', $student))
        ->assertRedirect(route('admin.users.edit', $student))
        ->assertSessionHas('success', "The password of {$student->fresh()->name} is reset to {$expected}.");
    expect(Hash::check($expected, $student->fresh()->password))->toBeTrue();
    auth()->logout();

    // the next sign-in: only a new password (no photo, contact number or terms)
    $this->post(route('login.store'), ['email' => $student->email, 'password' => $expected])->assertSessionHasNoErrors();
    $this->get(route('dashboard'))->assertRedirect(route('account.setup'));
    $this->get(route('account.setup'))->assertInertia(fn (Assert $page) => $page->component('Auth/AccountSetup')->where('passwordOnly', true));
    $this->put(route('account.setup.update'), ['password' => $expected, 'password_confirmation' => $expected])->assertSessionHasErrors('password');
    $this->put(route('account.setup.update'), ['password' => 'MyOwnPass123!', 'password_confirmation' => 'MyOwnPass123!'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard'));
    expect($student->fresh()->needsAccountSetup())->toBeFalse();
    $this->get(route('dashboard'))->assertOk();
    auth()->logout();

    // administrators and activity organizers: reset too, but never made to change it
    $this->actingAs($this->admin)->post(route('admin.users.reset-password', $this->organizer))->assertSessionHas('success');
    expect($this->organizer->fresh()->needsAccountSetup())->toBeFalse();
    // not one's own (Account Settings), and administrators only
    $this->actingAs($this->admin)->post(route('admin.users.reset-password', $this->admin))->assertForbidden();
    $this->actingAs($this->organizer)->post(route('admin.users.reset-password', $student))->assertForbidden();
});
