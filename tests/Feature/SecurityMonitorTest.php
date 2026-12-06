<?php

use App\Models\ActivityLog;
use App\Models\BlockedIp;
use App\Models\User;
use App\Support\IpBlocklist;
use Database\Seeders\DatabaseSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * System > Security Monitor: sign-in attacks and locks right now, unlocking, and blocking IP addresses.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    $this->admin = User::where('email', 'admin@campustrack.test')->first();
    $this->organizer = User::where('email', 'organizer@campustrack.test')->first();
    $this->participant = User::where('email', 'participant@campustrack.test')->first();
});

it('shows the monitor to administrators only, with the accounts tried and their locks, and unlocks them', function () {
    $this->actingAs($this->organizer)->get(route('admin.security.index'))->assertForbidden();
    auth()->logout();

    // five wrong passwords lock the account (from this IP)
    foreach (range(1, 5) as $attempt) {
        $this->post(route('login'), ['email' => $this->participant->email, 'password' => 'wrong-password']);
    }

    $this->actingAs($this->admin)->get(route('admin.security.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Security/Monitor', false)
            ->where('totals.failed_hour', 5)
            ->where('level.key', 'elevated')
            ->where('accounts.0.email', $this->participant->email)
            ->where('accounts.0.failures', 5)
            ->where('accounts.0.locked_ips.0.ip', '127.0.0.1')
            ->where('ips.0.ip', '127.0.0.1')
            ->has('events', 7)); // the sign-out, 5 failed sign-ins and the lock

    // a log in full: why it happened, the email tried and its lock
    $locked = ActivityLog::where('action', 'login.locked')->latest('id')->first();
    $this->actingAs($this->admin)->getJson(route('admin.security.logs.show', $locked))
        ->assertOk()
        ->assertJsonPath('log.action', 'login.locked')
        ->assertJsonPath('log.email_tried', $this->participant->email)
        ->assertJsonPath('log.account_locked', true)
        ->assertJsonPath('log.ip', '127.0.0.1')
        ->assertJsonPath('log.why', fn (string $why) => str_contains($why, '5 wrong passwords'));
    $this->actingAs($this->organizer)->getJson(route('admin.security.logs.show', $locked))->assertForbidden();
    // only sign-in and security logs
    $other = ActivityLog::create(['category' => 'programs', 'action' => 'admin.programs.store', 'description' => 'Created program']);
    $this->actingAs($this->admin)->getJson(route('admin.security.logs.show', $other))->assertNotFound();

    $this->actingAs($this->admin)->postJson(route('admin.security.unlock'), ['type' => 'account', 'email' => $this->participant->email, 'ip' => '127.0.0.1'])
        ->assertOk()->assertJsonPath('message', "Sign-in unlocked for {$this->participant->email} from 127.0.0.1.");

    $this->actingAs($this->admin)->get(route('admin.security.index'))
        ->assertInertia(fn (Assert $page) => $page->where('accounts.0.locked_ips', []));
});

it('blocks an IP address (never your own) until it is unblocked', function () {
    $this->actingAs($this->organizer)->postJson(route('admin.security.block'), ['ip' => '203.0.113.9', 'duration' => 'forever'])->assertForbidden();

    // your own address: refused
    $this->actingAs($this->admin)->postJson(route('admin.security.block'), ['ip' => '127.0.0.1', 'duration' => '60'])
        ->assertUnprocessable()->assertJsonValidationErrors('ip');

    $this->actingAs($this->admin)->postJson(route('admin.security.block'), ['ip' => '203.0.113.9', 'duration' => '1440'])
        ->assertOk()->assertJsonPath('message', 'The IP address 203.0.113.9 is blocked for 24 hours.');
    expect(IpBlocklist::isBlocked('203.0.113.9'))->toBeTrue();
    // kept in its own table, with who blocked it and until when
    $row = BlockedIp::where('ip_address', '203.0.113.9')->first();
    expect($row->blocked_by)->toBe($this->admin->id)
        ->and($row->expires_at->greaterThan(now()->addHours(23)))->toBeTrue();

    // every request from it is refused, signed in or not; other addresses are not
    auth()->logout();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get(route('login'))->assertForbidden()->assertSee('Access blocked');
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->getJson('/up')->assertForbidden();
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->get(route('login'))->assertOk();

    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->actingAs($this->admin)->get(route('admin.security.index'))
        ->assertInertia(fn (Assert $page) => $page->where('blockedIps.0.ip', '203.0.113.9'));

    $this->actingAs($this->admin)->deleteJson(route('admin.security.unblock'), ['ip' => '203.0.113.9'])->assertOk();
    expect(BlockedIp::where('ip_address', '203.0.113.9')->exists())->toBeFalse();
    auth()->logout();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get(route('login'))->assertOk();

    // a block that has ended no longer counts
    IpBlocklist::block('203.0.113.10', 60);
    $this->travel(61)->minutes();
    expect(IpBlocklist::isBlocked('203.0.113.10'))->toBeFalse();

    // the way back in from the server
    IpBlocklist::block('203.0.113.11', null);
    $this->artisan('security:unblock', ['ip' => '203.0.113.11'])->expectsOutput('203.0.113.11 is unblocked.')->assertSuccessful();
    IpBlocklist::block('203.0.113.12', null);
    $this->artisan('security:unblock', ['--all' => true])->assertSuccessful();
    expect(IpBlocklist::all())->toBeEmpty();
});

it('shows the threat level and the suspicious IP addresses on the administrator\'s dashboard', function () {
    foreach (range(1, 3) as $attempt) {
        $this->post(route('login'), ['email' => 'nobody@campustrack.test', 'password' => 'wrong-password']);
    }

    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Dashboard', false)
            ->where('security.level.key', 'normal')
            ->where('security.ips.0.ip', '127.0.0.1')
            ->where('security.ips.0.failures', 3)
            ->where('security.yourIp', '127.0.0.1')
            ->has('security.durations', 4));
});
