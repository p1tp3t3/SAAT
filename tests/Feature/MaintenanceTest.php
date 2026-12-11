<?php

use App\Models\Notification;
use App\Models\User;
use App\Support\Maintenance;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Maintenance mode (Settings): everyone but the administrators is sent to the maintenance page while it runs, on a
 * schedule, with a reason the users are notified of. The administrators' sign-in page (/admin/login/{password}, its
 * key hashed in ADMIN_LOGIN_PASSWORD) stays open.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    $this->admin = User::where('email', 'admin@campustrack.test')->first();
    $this->participant = User::where('email', 'participant@campustrack.test')->first();
    $this->organizer = User::where('email', 'organizer@campustrack.test')->first();
});

it('turns maintenance mode on now: everyone but the administrators goes to the maintenance page, and is notified', function () {
    $this->actingAs($this->admin)->get(route('admin.settings.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('maintenanceForm.enabled', false)->where('maintenance.active', false));

    // just turned on (no schedule, no reason): now, until it is turned off
    $this->actingAs($this->admin)->put(route('admin.settings.maintenance'), ['enabled' => true])->assertSessionHasNoErrors();
    expect(Maintenance::active())->toBeTrue()->and(Maintenance::props()['ends_at'])->toBeNull()->and(Maintenance::props()['reason'])->toBeNull();
    $this->actingAs($this->participant)->get(route('dashboard'))->assertRedirect(route('maintenance'));
    $this->actingAs($this->admin)->put(route('admin.settings.maintenance'), ['enabled' => false])->assertSessionHasNoErrors();
    Notification::query()->delete();

    // as an API call (the page's toast): JSON with the message and the state
    $this->actingAs($this->admin)->putJson(route('admin.settings.maintenance'), ['enabled' => false])->assertOk()->assertJsonPath('message', 'Maintenance mode is off.')->assertJsonPath('maintenance.active', false);

    // only administrators
    $this->actingAs($this->organizer)->put(route('admin.settings.maintenance'), ['enabled' => true, 'reason' => 'x'])->assertForbidden();

    $this->actingAs($this->admin)->put(route('admin.settings.maintenance'), ['enabled' => true, 'reason' => 'Server upgrade', 'ends_at' => now()->addHours(2)->format('Y-m-d\TH:i')])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(Maintenance::active())->toBeTrue();

    // the users are notified (not the administrators)
    expect(Notification::where('type', 'maintenance')->where('user_id', $this->participant->id)->value('body'))->toContain('Server upgrade');
    expect(Notification::where('type', 'maintenance')->where('user_id', $this->admin->id)->exists())->toBeFalse();

    // pages: to the maintenance page; Inertia visits: a full load of it; other requests: 503
    $this->actingAs($this->participant)->get(route('dashboard'))->assertRedirect(route('maintenance'));
    $this->actingAs($this->participant)->get(route('dashboard'), ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', route('maintenance'));
    $this->actingAs($this->participant)->getJson(route('dashboard'))->assertStatus(503)->assertJsonPath('maintenance.reason', 'Server upgrade');
    $this->actingAs($this->participant)->get(route('maintenance'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Maintenance/Index')->where('maintenance.active', true)->where('maintenance.reason', 'Server upgrade'));

    // its state stays open (the pages re-check it)
    $this->actingAs($this->participant)->getJson(route('maintenance.status'))->assertOk()->assertJsonPath('active', true)->assertJsonPath('reason', 'Server upgrade');

    // guests too: no signing in
    auth()->logout();
    $this->get(route('login'))->assertRedirect(route('maintenance'));
    $this->post(route('login'), ['email' => $this->participant->email, 'password' => 'Password123!'])->assertStatus(503);
    $this->assertGuest();

    // administrators carry on (the maintenance page sends them back)
    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk();
    $this->actingAs($this->admin)->get(route('maintenance'))->assertRedirect(route('dashboard'));

    // off: everyone is back, and told
    $this->actingAs($this->admin)->put(route('admin.settings.maintenance'), ['enabled' => false])->assertSessionHasNoErrors();
    expect(Maintenance::active())->toBeFalse();
    expect(Notification::where('type', 'maintenance')->where('user_id', $this->participant->id)->where('title', 'Maintenance is over')->exists())->toBeTrue();
    $this->actingAs($this->participant)->get(route('dashboard'))->assertOk();
    $this->actingAs($this->participant)->get(route('maintenance'))->assertRedirect(route('dashboard'));
});

it('schedules maintenance: it starts and ends on time', function () {
    $start = now()->addDay()->setTime(8, 0);
    $this->actingAs($this->admin)->put(route('admin.settings.maintenance'), [
        'enabled' => true,
        'reason' => '<p><strong>Database</strong> upgrade</p>',
        'starts_at' => $start->format('Y-m-d\TH:i'),
        'ends_at' => $start->copy()->addHours(2)->format('Y-m-d\TH:i'),
    ])->assertSessionHasNoErrors();

    // scheduled: not yet; the users are told when
    expect(Maintenance::active())->toBeFalse()->and(Maintenance::scheduled())->toBeTrue();
    expect(Notification::where('type', 'maintenance')->where('user_id', $this->participant->id)->value('title'))->toStartWith('Scheduled maintenance: ');
    $this->actingAs($this->participant)->get(route('dashboard'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('maintenance.scheduled', true)->where('maintenance.reason_text', 'Database upgrade'));

    // the scheduler: nothing yet
    $this->artisan('maintenance:check')->expectsOutput('Maintenance is scheduled.')->assertSuccessful();

    // started: the scheduler notices it once, and the users are told
    $this->travelTo($start->copy()->addMinutes(5));
    $this->actingAs($this->participant)->get(route('dashboard'))->assertRedirect(route('maintenance'));
    $this->artisan('maintenance:check')->expectsOutput('Maintenance started.')->assertSuccessful();
    $this->artisan('maintenance:check')->expectsOutput('Maintenance is running.')->assertSuccessful();
    expect(Notification::where('user_id', $this->participant->id)->where('title', 'The system is now under maintenance')->count())->toBe(1);

    // ended on its own: noticed too
    $this->travelTo($start->copy()->addHours(2)->addMinute());
    $this->actingAs($this->participant)->get(route('dashboard'))->assertOk();
    $this->artisan('maintenance:check')->expectsOutput('Maintenance ended.')->assertSuccessful();
    expect(Notification::where('user_id', $this->participant->id)->where('title', 'Maintenance is over')->count())->toBe(1);
    $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertInertia(fn (Assert $page) => $page->where('maintenanceForm.enabled', false));

    // the end must come after the start
    $this->actingAs($this->admin)->put(route('admin.settings.maintenance'), [
        'enabled' => true, 'reason' => 'x', 'starts_at' => now()->addDays(2)->format('Y-m-d\TH:i'), 'ends_at' => now()->addDay()->format('Y-m-d\TH:i'),
    ])->assertSessionHasErrors('ends_at');
});

it("opens the administrators' sign-in page only during maintenance, with its hashed key, for administrators only", function () {
    config(['app.admin_login_password' => Hash::make('secret-key-123')]);

    // outside maintenance: no such page, and administrators use the usual sign-in page
    $this->get('/admin/login/secret-key-123')->assertNotFound();
    $this->post('/admin/login/secret-key-123', ['email' => $this->admin->email, 'password' => 'Password123!'])->assertNotFound();
    $this->post(route('login'), ['email' => $this->admin->email, 'password' => 'Password123!'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($this->admin);
    auth()->logout();

    // a scheduled maintenance that has not started yet: still closed
    Maintenance::enable(now()->addHour(), now()->addHours(2), 'Later', $this->admin);
    $this->get('/admin/login/secret-key-123')->assertNotFound();

    // maintenance running: the usual page is closed, this one opens
    Maintenance::enable(null, null, 'Upgrade', $this->admin);
    $this->get(route('login'))->assertRedirect(route('maintenance'));

    // no key set, or the wrong key: as if the page did not exist
    config(['app.admin_login_password' => null]);
    $this->get('/admin/login/secret-key-123')->assertNotFound();
    config(['app.admin_login_password' => Hash::make('secret-key-123')]);
    $this->get('/admin/login/wrong-key-123')->assertNotFound();
    $this->post('/admin/login/wrong-key-123', ['email' => $this->admin->email, 'password' => 'Password123!'])->assertNotFound();

    $this->get('/admin/login/secret-key-123')
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login')->where('adminKey', 'secret-key-123'));

    // only administrators sign in there
    $this->post('/admin/login/secret-key-123', ['email' => $this->participant->email, 'password' => 'Password123!'])->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->post('/admin/login/secret-key-123', ['email' => $this->admin->email, 'password' => 'Password123!'])
        ->assertInertia(fn (Assert $page) => $page->component('Auth/Login')->where('signedIn.redirect', route('dashboard', absolute: false)));
    $this->assertAuthenticatedAs($this->admin);

    // maintenance over: closed again
    auth()->logout();
    Maintenance::disable($this->admin);
    $this->get('/admin/login/secret-key-123')->assertNotFound();
});
