<?php

use App\Models\SystemSetting;
use App\Models\User;
use App\Support\AdminLogin;
use App\Support\DefaultLocation;
use App\Support\MailSettings;
use App\Support\Maintenance;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Settings: the email (SMTP) settings, and the key of the administrators' sign-in page.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    $this->admin = User::where('email', 'admin@campustrack.test')->first();
    $this->organizer = User::where('email', 'organizer@campustrack.test')->first();
});

it('saves the email (SMTP) settings, keeps the password encrypted, and uses them for every email', function () {
    $this->actingAs($this->admin)->get(route('admin.settings.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('mailForm.source', 'env')->missing('mailForm.password'));

    config(['mail.mailers.smtp.port' => 465, 'mail.mailers.smtp.host' => 'smtp.example.test']);
    $values = ['username' => 'mailer', 'password' => 's3cret-pass', 'from_address' => 'noreply@example.test'];

    $this->actingAs($this->organizer)->put(route('admin.settings.mail'), $values)->assertForbidden();
    $this->actingAs($this->admin)->put(route('admin.settings.mail'), [...$values, 'from_address' => 'nope', 'username' => ''])
        ->assertSessionHasErrors(['from_address', 'username']);

    $this->actingAs($this->admin)->put(route('admin.settings.mail'), $values)->assertSessionHasNoErrors()->assertRedirect();

    // the password: encrypted, never sent back
    $stored = SystemSetting::where('key', 'mail')->value('value');
    expect(json_encode($stored))->not->toContain('s3cret-pass');
    $this->actingAs($this->admin)->get(route('admin.settings.index'))
        ->assertInertia(fn (Assert $page) => $page->where('mailForm.source', 'settings')->where('mailForm.host', 'smtp.example.test')->where('mailForm.has_password', true)->missing('mailForm.password'));

    // applied: they replace .env's
    MailSettings::apply();
    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp.example.test')
        ->and(config('mail.mailers.smtp.scheme'))->toBe('smtps')
        ->and(config('mail.mailers.smtp.password'))->toBe('s3cret-pass')
        ->and(config('mail.from.address'))->toBe('noreply@example.test')
        ->and(config('mail.from.name'))->toBe(config('app.name'));

    // an empty password keeps the saved one (the server stays the saved one)
    $this->actingAs($this->admin)->put(route('admin.settings.mail'), [...$values, 'password' => '', 'username' => 'other'])->assertSessionHasNoErrors();
    MailSettings::apply();
    expect(config('mail.mailers.smtp.password'))->toBe('s3cret-pass')->and(config('mail.mailers.smtp.username'))->toBe('other')->and(config('mail.mailers.smtp.host'))->toBe('smtp.example.test');

    // a server that cannot be reached (for the test email below)
    SystemSetting::put('mail', [...SystemSetting::get('mail'), 'host' => '127.0.0.1', 'port' => 1, 'encryption' => 'tls']);

    // as API calls (the page's toasts): JSON with the message; refused: 422 with the errors by field
    $this->actingAs($this->admin)->putJson(route('admin.settings.mail'), [...$values, 'password' => ''])
        ->assertOk()->assertJsonPath('message', 'Email settings saved.')->assertJsonMissingPath('mailForm.password');
    $this->actingAs($this->admin)->putJson(route('admin.settings.mail'), [...$values, 'username' => ''])->assertStatus(422)->assertJsonValidationErrors(['username']);
    $this->actingAs($this->admin)->postJson(route('admin.settings.mail.test'), ['to' => 'someone@example.test'])
        ->assertStatus(422)->assertJson(fn ($json) => $json->where('message', fn ($message) => str_starts_with($message, 'The test email could not be sent'))->etc());
    $this->actingAs($this->admin)->postJson(route('admin.settings.clear-cache'))->assertOk()->assertJsonPath('message', fn ($message) => str_starts_with($message, 'Optimization cleared'));

    // a test email: an address is needed; a server that cannot be reached is reported, not an error page
    $this->actingAs($this->admin)->post(route('admin.settings.mail.test'), ['to' => 'nope'])->assertSessionHasErrors('to');
    $this->actingAs($this->admin)->post(route('admin.settings.mail.test'), ['to' => 'someone@example.test'])
        ->assertRedirect()->assertSessionHas('error', fn ($message) => str_starts_with($message, 'The test email could not be sent'));
});

it('changes the key of the administrators\' sign-in page: the current key first, the new one hashed in .env', function () {
    // a copy of .env, so the real one is never touched
    $dir = storage_path('framework/testing/env-'.uniqid());
    File::ensureDirectoryExists($dir);
    File::put($dir.'/.env', "APP_NAME=Test\nADMIN_LOGIN_PASSWORD=\n");
    app()->useEnvironmentPath($dir);

    // no key yet: the current key is not asked for
    config(['app.admin_login_password' => null]);
    $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertInertia(fn (Assert $page) => $page->where('adminLogin.configured', false));
    $this->actingAs($this->organizer)->put(route('admin.settings.admin-login'), ['password' => 'first-key-123', 'password_confirmation' => 'first-key-123'])->assertForbidden();
    $this->actingAs($this->admin)->put(route('admin.settings.admin-login'), ['password' => 'bad key!', 'password_confirmation' => 'bad key!'])->assertSessionHasErrors('password');
    $this->actingAs($this->admin)->put(route('admin.settings.admin-login'), ['password' => 'first-key-123', 'password_confirmation' => 'other-key-123'])->assertSessionHasErrors('password');
    $this->actingAs($this->admin)->put(route('admin.settings.admin-login'), ['password' => 'first-key-123', 'password_confirmation' => 'first-key-123'])->assertSessionHasNoErrors();

    expect(AdminLogin::configured())->toBeTrue()->and(AdminLogin::check('first-key-123'))->toBeTrue();
    $env = File::get($dir.'/.env');
    expect($env)->toContain("ADMIN_LOGIN_PASSWORD='\$2y\$")->not->toContain('first-key-123')->toContain('APP_NAME=Test');

    // then: the current key is needed, and must be right
    $this->actingAs($this->admin)->put(route('admin.settings.admin-login'), ['current_password' => 'wrong-key-123', 'password' => 'second-key-123', 'password_confirmation' => 'second-key-123'])
        ->assertSessionHasErrors('current_password');
    $this->actingAs($this->admin)->put(route('admin.settings.admin-login'), ['current_password' => 'first-key-123', 'password' => 'second-key-123', 'password_confirmation' => 'second-key-123'])
        ->assertSessionHasNoErrors();
    expect(AdminLogin::check('second-key-123'))->toBeTrue()->and(AdminLogin::check('first-key-123'))->toBeFalse();
    expect(substr_count(File::get($dir.'/.env'), 'ADMIN_LOGIN_PASSWORD='))->toBe(1);

    // the old address is gone, the new one opens (the page opens during maintenance only)
    auth()->logout();
    Maintenance::enable(null, null, 'Upgrade', $this->admin);
    $this->get('/admin/login/first-key-123')->assertNotFound();
    $this->get('/admin/login/second-key-123')->assertOk();

    File::deleteDirectory($dir);
});

it('sets the default location: where the maps start and new days without a pin are placed', function () {
    $this->actingAs($this->admin)->get(route('admin.settings.index'))
        ->assertInertia(fn (Assert $page) => $page->where('defaultLocation.label', DefaultLocation::CAMPUS)->where('defaultLocation.latitude', (float) config('geofence.default_latitude')));

    $place = ['latitude' => 6.91234567, 'longitude' => 122.0712345];
    $this->actingAs($this->organizer)->putJson(route('admin.settings.location'), $place)->assertForbidden();
    $this->actingAs($this->admin)->putJson(route('admin.settings.location'), [...$place, 'latitude' => 95])
        ->assertStatus(422)->assertJsonValidationErrors(['latitude']);
    $this->putJson(route('admin.settings.location'), $place)->assertOk()->assertJsonPath('defaultLocation.label', 'the default location');

    // every page has it (the maps start there)
    $this->actingAs($this->organizer)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('defaultLocation', ['latitude' => 6.9123457, 'longitude' => 122.0712345, 'label' => 'the default location']));
    $day = makeActivity(['title' => 'Without a pin', 'organizer_id' => $this->organizer->id, 'start_date' => now()->addDay(), 'end_date' => now()->addDay()->addHour()])->days()->first();
    expect((float) $day->latitude)->toBe(6.9123457)->and((float) $day->longitude)->toBe(122.0712345);
});
