<?php

use App\Http\Requests\Auth\LoginRequest;
use App\Models\ActivityLog;
use App\Models\Program;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The administrator's side: programs (archived when in use), the users' activity log and the system dashboard.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    $this->admin = User::where('email', 'admin@campustrack.test')->first();
    $this->manager = User::where('email', 'organizer@campustrack.test')->first();
});

it('deletes a program nothing uses and archives one in use', function () {
    $unused = Program::create(['program_name' => 'Unused Program', 'abbreviation' => 'UNUSED']);
    $used = Program::create(['program_name' => 'Used Program', 'abbreviation' => 'USED']);
    User::factory()->participant()->create()->setProgram($used->id);

    $this->actingAs($this->admin)->get(route('admin.programs.index'))
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Programs/Index', false)
            ->where('programs', fn ($programs) => collect($programs)->firstWhere('abbreviation', 'UNUSED')['deletable'] === true
                && collect($programs)->firstWhere('abbreviation', 'USED')['deletable'] === false));

    $this->actingAs($this->admin)->deleteJson(route('admin.programs.destroy', $unused))->assertOk()->assertJson(['archived' => false]);
    expect(Program::find($unused->id))->toBeNull();

    $this->actingAs($this->admin)->deleteJson(route('admin.programs.destroy', $used))->assertOk()->assertJson(['archived' => true]);
    expect($used->fresh()->isArchived())->toBeTrue();

    // archived: on its own tab, and no longer offered for new activities
    $this->actingAs($this->admin)->get(route('admin.programs.index'))
        ->assertInertia(fn (Assert $page) => $page->where('archivedCount', 1)
            ->where('programs', fn ($programs) => ! collect($programs)->contains('abbreviation', 'USED')));
    $this->actingAs($this->admin)->get(route('admin.programs.index', ['view' => 'archived']))
        ->assertInertia(fn (Assert $page) => $page->where('view', 'archived')->has('programs', 1)->where('programs.0.abbreviation', 'USED'));
    $this->actingAs($this->manager)->get(route('admin.activities.create'))
        ->assertInertia(fn (Assert $page) => $page->where('programs', fn ($programs) => ! collect($programs)->contains('abbreviation', 'USED')));

    // restored
    $this->actingAs($this->admin)->postJson(route('admin.programs.restore', $used))->assertOk();
    expect($used->fresh()->isArchived())->toBeFalse();
});

it('logs the changes users make, with who, what and the result', function () {
    $program = Program::create(['program_name' => 'Logged Program', 'abbreviation' => 'LOG']);

    $this->actingAs($this->admin)->putJson(route('admin.programs.update', $program), ['program_name' => 'Logged Program 2', 'abbreviation' => 'LOG'])->assertOk();

    $entry = ActivityLog::where('action', 'admin.programs.update')->latest('id')->first();
    expect($entry)->not->toBeNull()
        ->and($entry->user_id)->toBe($this->admin->id)
        ->and($entry->category)->toBe('programs')
        ->and($entry->subject_id)->toBe($program->id);

    // refused (invalid) requests change nothing, so they are not logged
    $before = ActivityLog::count();
    $this->actingAs($this->admin)->putJson(route('admin.programs.update', $program), ['program_name' => '', 'abbreviation' => ''])->assertUnprocessable();
    expect(ActivityLog::count())->toBe($before);
});

it('logs sign-ins, failed sign-ins and refused (deactivated) accounts', function () {
    $this->post(route('login'), ['email' => 'admin@campustrack.test', 'password' => 'wrong-password'])->assertSessionHasErrors('email');
    expect(ActivityLog::where('action', 'login.failed')->count())->toBe(1);

    $this->post(route('login'), ['email' => 'admin@campustrack.test', 'password' => 'Password123!']);
    $this->assertAuthenticatedAs($this->admin);
    expect(ActivityLog::where('action', 'login')->where('user_id', $this->admin->id)->count())->toBe(1);
    auth()->logout();

    $this->manager->forceFill(['is_active' => false])->save();
    $this->post(route('login'), ['email' => 'organizer@campustrack.test', 'password' => 'Password123!'])->assertSessionHasErrors('email');
    $this->assertGuest();
    expect(ActivityLog::where('action', 'login.refused')->where('user_id', $this->manager->id)->count())->toBe(1)
        ->and(ActivityLog::where('action', 'login')->where('user_id', $this->manager->id)->count())->toBe(0);

    // the admin sees them on the dashboard, but single failures are not notified
    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Dashboard', false)
            ->where('stats.failed_sign_ins_today', 2)
            ->has('failedSignIns', 2)
            ->missing('predictions'));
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
        ->and(ActivityLog::where('action', 'login.locked')->value('user_id'))->toBe($this->manager->id);
    $this->expected = 1;
    $securityAlerts();
});

it('shows the activity log to administrators only, with validated filters', function () {
    ActivityLog::create(['user_id' => $this->manager->id, 'category' => 'activities', 'action' => 'admin.activities.store', 'description' => 'Created activity "Fair"']);
    ActivityLog::create(['user_id' => $this->admin->id, 'category' => 'users', 'action' => 'admin.users.store', 'description' => 'Created user Ana']);

    $this->actingAs($this->admin)->get(route('admin.activity-logs.index', ['category' => 'activities']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/ActivityLogs/Index', false)
            ->has('entries', 1)
            ->where('entries.0.description', 'Created activity "Fair"')
            ->where('entries.0.user.name', $this->manager->name)
            ->where('filters', ['category' => 'activities']));

    $this->actingAs($this->admin)->get(route('admin.activity-logs.index', ['search' => 'Created user']))
        ->assertInertia(fn (Assert $page) => $page->has('entries', 1)->where('entries.0.category', 'users'));

    $this->actingAs($this->admin)->from(route('admin.activity-logs.index'))
        ->get(route('admin.activity-logs.index', ['category' => 'wizardry', 'date_from' => '2026-12-02', 'date_to' => '2026-12-01']))
        ->assertSessionHasErrors(['category', 'date_to']);

    $this->actingAs($this->manager)->get(route('admin.activity-logs.index'))->assertForbidden();
});

it('narrows the users list to active or deactivated accounts (the dashboard cards)', function () {
    $this->manager->forceFill(['is_active' => false])->save();

    $this->actingAs($this->admin)->get(route('admin.users.index', ['status' => 'inactive']))
        ->assertInertia(fn (Assert $page) => $page->where('filters', ['status' => 'inactive'])
            ->where('users', fn ($users) => collect($users)->pluck('id')->all() === [$this->manager->id]));
    $this->actingAs($this->admin)->get(route('admin.users.index', ['status' => 'active']))
        ->assertInertia(fn (Assert $page) => $page->where('users', fn ($users) => collect($users)->isNotEmpty() && collect($users)->every(fn ($user) => $user['is_active'])));
    $this->actingAs($this->admin)->from(route('admin.users.index'))->get(route('admin.users.index', ['status' => 'sleeping']))->assertSessionHasErrors('status');
});
