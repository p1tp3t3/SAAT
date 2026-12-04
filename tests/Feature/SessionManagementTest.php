<?php

use App\Models\ActivityLog;
use App\Models\SessionRevokeRequest;
use App\Models\User;
use App\Support\UserSessions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * One device at a time for participants: a second device is refused at sign-in (LoginRequest), the participant
 * asks an administrator (SessionRevokeRequestStoreRequest), who signs the other device out (RevokeUserSessionsRequest).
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

it('signs a participant in on one device only and lets them ask the administrator for a sign-out', function () {
    ($this->signInElsewhere)($this->participant);

    $response = $this->post(route('login'), ['email' => 'participant@campustrack.test', 'password' => 'Password123!']);
    $response->assertSessionHasErrors(['email' => UserSessions::CONFLICT_MESSAGE])->assertSessionHas('session_conflict');
    $token = session('session_conflict');
    $this->assertGuest();
    expect(ActivityLog::where('action', 'login.blocked')->where('user_id', $this->participant->id)->count())->toBe(1);

    // a wrong or made-up token asks nothing
    $this->post(route('session-requests.store'), ['token' => 'made-up'])->assertSessionHasErrors('token');
    expect(SessionRevokeRequest::count())->toBe(0);

    // the token that came with the refusal does (once per account: asking again updates it)
    $this->post(route('session-requests.store'), ['token' => $token])->assertRedirect(route('login'))->assertSessionHas('status');
    $this->post(route('session-requests.store'), ['token' => $token])->assertRedirect(route('login'));
    expect(SessionRevokeRequest::pending()->where('user_id', $this->participant->id)->count())->toBe(1);

    // the administrator sees it, with the device, and in the bell
    $this->actingAs($this->admin)->get(route('admin.sessions.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Sessions/Index', false)
            ->missing('requests')
            ->where('sessions', fn ($sessions) => collect($sessions)->contains(fn ($row) => $row['user']['id'] === $this->participant->id
                && $row['asked'] === true
                && $row['expires_in'] === '1 hour from now' // used a minute ago, ends after the 120-minute lifetime
                && filled($row['expires_at'])
                && $row['device'] === 'Chrome on Android'
                && ! str_contains(json_encode($row), 'phone-session'))));
    $this->actingAs($this->admin)->get(route('notifications.index'))
        ->assertInertia(fn (Assert $page) => $page->where('items', fn ($items) => collect($items)->contains('type', 'session')));

    // and signs the other device out: its session ends, the request is approved
    $this->actingAs($this->admin)->deleteJson(route('admin.sessions.destroy', $this->participant))->assertOk();
    expect(DB::table('sessions')->where('user_id', $this->participant->id)->exists())->toBeFalse()
        ->and(SessionRevokeRequest::first()->status)->toBe('approved')
        ->and(ActivityLog::where('action', 'admin.sessions.destroy')->exists())->toBeTrue();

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

it('refuses a request when the other device already signed out, and keeps session management for administrators', function () {
    $token = UserSessions::requestToken($this->participant);
    $this->post(route('session-requests.store'), ['token' => $token])
        ->assertSessionHasErrors(['token' => 'Your account is no longer signed in on another device. You can sign in now.']);

    ($this->signInElsewhere)($this->participant);
    $this->post(route('session-requests.store'), ['token' => $token])->assertSessionHasNoErrors();
    expect(SessionRevokeRequest::pending()->count())->toBe(1);

    $this->actingAs($this->participant)->get(route('admin.sessions.index'))->assertForbidden();
    $this->actingAs($this->participant)->deleteJson(route('admin.sessions.destroy', $this->participant))->assertForbidden();

    // the other device signed out by itself: the request leaves the bell
    DB::table('sessions')->where('user_id', $this->participant->id)->delete();
    $this->actingAs($this->admin)->get(route('notifications.index'))
        ->assertInertia(fn (Assert $page) => $page->where('items', fn ($items) => ! collect($items)->contains('type', 'session')));
});

it('signs in as JSON for the sign-in page: a success message and where to go, or the conflict token', function () {
    $this->postJson(route('login'), ['email' => 'admin@campustrack.test', 'password' => 'Password123!'])
        ->assertOk()
        ->assertJson(['message' => 'Signed in successfully. Welcome back, '.$this->admin->name.'!', 'redirect' => route('dashboard')]);
    $this->assertAuthenticatedAs($this->admin);
    auth()->logout();

    $this->postJson(route('login'), ['email' => 'admin@campustrack.test', 'password' => 'wrong-password'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');

    ($this->signInElsewhere)($this->participant);
    $token = $this->postJson(route('login'), ['email' => 'participant@campustrack.test', 'password' => 'Password123!'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', UserSessions::CONFLICT_MESSAGE)
        ->json('session_conflict');
    $this->assertGuest();
    expect(UserSessions::userFromToken($token)?->id)->toBe($this->participant->id);
});
