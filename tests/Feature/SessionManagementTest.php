<?php

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\UserSessions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * One device at a time for participants: a second device is refused at sign-in (LoginRequest); an administrator
 * can sign the other device out on the Sessions page (RevokeUserSessionsRequest).
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    $this->admin = User::where('email', 'admin@campustrack.test')->first();
    $this->participant = User::where('email', 'participant@campustrack.test')->first();

    // the participant's phone, signed in a minute ago
    $this->signInElsewhere = fn (User $user, int $minutesAgo = 1) => DB::table('sessions')->insert([
        'id' => 'phone-session-'.$user->id,
        'user_id' => $user->id,
        'ip_address' => '10.0.0.7',
        'user_agent' => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/126.0 Mobile Safari/537.36',
        'payload' => '',
        'last_activity' => now()->subMinutes($minutesAgo)->getTimestamp(),
    ]);
});

it('signs a participant in on one device only, and lets the administrator sign the other device out', function () {
    ($this->signInElsewhere)($this->participant);

    $this->post(route('login'), ['email' => 'participant@campustrack.test', 'password' => 'Password123!'])
        ->assertSessionHasErrors(['email' => UserSessions::CONFLICT_MESSAGE]);
    $this->assertGuest();
    expect(ActivityLog::where('action', 'login.blocked')->where('user_id', $this->participant->id)->count())->toBe(1);

    // the administrator sees the device
    $this->actingAs($this->admin)->get(route('admin.sessions.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Sessions/Index', false)
            ->where('sessions', fn ($sessions) => collect($sessions)->contains(fn ($row) => $row['user']['id'] === $this->participant->id
                && $row['expires_in'] === '1 hour from now' // used a minute ago, ends after the 120-minute lifetime
                && filled($row['expires_at'])
                && $row['device'] === 'Chrome on Android'
                && ! array_key_exists('asked', $row)
                && ! str_contains(json_encode($row), 'phone-session'))));

    // and signs it out: its session ends
    $this->actingAs($this->admin)->deleteJson(route('admin.sessions.destroy', $this->participant))->assertOk();
    expect(DB::table('sessions')->where('user_id', $this->participant->id)->exists())->toBeFalse()
        ->and(ActivityLog::where('action', 'admin.sessions.destroy')->exists())->toBeTrue();

    // the ended session is gone from the sessions table, but its device stays in the sign-out's log entry
    $log = ActivityLog::where('action', 'admin.sessions.destroy')->latest('id')->first();
    expect($log->properties['devices'])->toHaveCount(1)
        ->and($log->properties['devices'][0])->toMatchArray(['device' => 'Chrome on Android', 'ip_address' => '10.0.0.7'])
        ->and($log->properties['devices'][0]['user_agent'])->toContain('Android 14')
        ->and($log->properties['result'])->toContain('Chrome on Android (10.0.0.7)');

    // nothing left to revoke (checked in the request)
    $this->actingAs($this->admin)->deleteJson(route('admin.sessions.destroy', $this->participant))
        ->assertUnprocessable()->assertJsonValidationErrors('user');
    auth()->logout();

    // the participant signs in on the new device
    $this->post(route('login'), ['email' => 'participant@campustrack.test', 'password' => 'Password123!'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($this->participant);
});

it('does not block a sign-in for an expired session or for staff', function () {
    // used longer ago than the session lifetime: no longer counts
    ($this->signInElsewhere)($this->participant, (int) config('session.lifetime') + 5);
    $this->post(route('login'), ['email' => 'participant@campustrack.test', 'password' => 'Password123!'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($this->participant);
    auth()->logout();

    // staff may use several devices
    ($this->signInElsewhere)($this->admin);
    $this->post(route('login'), ['email' => 'admin@campustrack.test', 'password' => 'Password123!'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($this->admin);
});

it('keeps session management for administrators, and no longer takes sign-out requests', function () {
    ($this->signInElsewhere)($this->participant);

    $this->actingAs($this->participant)->get(route('admin.sessions.index'))->assertForbidden();
    $this->actingAs($this->participant)->deleteJson(route('admin.sessions.destroy', $this->participant))->assertForbidden();

    expect(Route::has('session-requests.store'))->toBeFalse();
});

it('signs in through the sign-in page (an Inertia form): the success message, then the dashboard, or the conflict message', function () {
    $this->post(route('login.store'), ['email' => 'admin@campustrack.test', 'password' => 'Password123!'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Auth/Login')
            ->where('signedIn.message', 'Signed in successfully. Welcome back, '.$this->admin->name.'!')
            ->where('signedIn.redirect', route('dashboard', absolute: false)));
    $this->assertAuthenticatedAs($this->admin);
    auth()->logout();

    $this->post(route('login.store'), ['email' => 'admin@campustrack.test', 'password' => 'wrong-password'])->assertSessionHasErrors('email');

    ($this->signInElsewhere)($this->participant);
    $this->post(route('login.store'), ['email' => 'participant@campustrack.test', 'password' => 'Password123!'])
        ->assertSessionHasErrors(['email' => UserSessions::CONFLICT_MESSAGE]);
    $this->assertGuest();
});
