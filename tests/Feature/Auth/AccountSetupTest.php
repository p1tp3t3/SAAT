<?php

use App\Models\Program;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The first sign-in: a new account adds its profile picture and contact number, chooses its own password and agrees
 * to the terms before using the system (its name is the administrator's).
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    $this->student = User::factory()->needsSetup()->student()->create(['password' => 'Given123!']);
    // the picture is uploaded on the page first (profile.photo.update)
    $this->student->profile->update(['avatar' => 'student.jpg']);
});

$valid = fn (array $overrides = []) => [
    'contact_number' => '09171234567',
    'password' => 'MyOwnPass123!',
    'password_confirmation' => 'MyOwnPass123!',
    'terms_accepted' => true,
    ...$overrides,
];

it('sends a new account to the account setup page until it is set up', function () {
    $this->actingAs($this->student)->get(route('dashboard'))->assertRedirect(route('account.setup'));
    $this->actingAs($this->student)->get(route('student.history'))->assertRedirect(route('account.setup'));

    $this->actingAs($this->student)->get(route('account.setup'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Auth/AccountSetup', false)->where('profile.email', $this->student->email));

    // signing out still works
    $this->actingAs($this->student)->post(route('logout'))->assertRedirect();
});

it('saves the contact number and the new password, then opens the dashboard', function () use ($valid) {
    $name = $this->student->name;

    $this->actingAs($this->student)->put(route('account.setup.update'), $valid())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $student = $this->student->fresh()->load('profile');
    expect($student->already_updated_profile)->toBeTrue()
        ->and($student->already_updated_password)->toBeTrue()
        ->and($student->needsAccountSetup())->toBeFalse()
        ->and($student->profile->contact_number)->toBe('09171234567')
        // the name stays the administrator's
        ->and($student->name)->toBe($name)
        ->and(Hash::check('MyOwnPass123!', $student->password))->toBeTrue();

    $this->actingAs($student)->get(route('dashboard'))->assertOk();
    // the setup page is done
    $this->actingAs($student)->get(route('account.setup'))->assertRedirect(route('dashboard'));
});

it('needs a profile picture, the terms agreed, a new password and a valid contact number', function () use ($valid) {
    $this->actingAs($this->student)->put(route('account.setup.update'), $valid(['terms_accepted' => false]))->assertSessionHasErrors('terms_accepted');
    $this->actingAs($this->student)->put(route('account.setup.update'), $valid(['password' => 'Given123!', 'password_confirmation' => 'Given123!']))
        ->assertSessionHasErrors(['password' => 'Choose a new password, not the one you were given.']);
    $this->actingAs($this->student)->put(route('account.setup.update'), $valid(['contact_number' => 'call me']))->assertSessionHasErrors('contact_number');

    $this->student->profile->update(['avatar' => null]);
    $this->actingAs($this->student->fresh())->put(route('account.setup.update'), $valid())->assertSessionHasErrors(['photo' => 'Add a profile picture.']);

    expect($this->student->fresh()->needsAccountSetup())->toBeTrue();
});

it('keeps the setup flags when the administrator changes a password later (the setup is a one-time submit)', function () {
    $admin = User::where('email', 'admin@campustrack.test')->first();
    $head = User::factory()->programHead()->create();
    expect($head->needsAccountSetup())->toBeFalse();

    $this->actingAs($admin)->get(route('admin.users.edit', $head))->assertOk();
    $this->actingAs($admin)->put(route('admin.users.update', $head), [
        'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => $head->email, 'role' => 'Program Head',
        'program_ids' => $head->headedPrograms()->pluck('program.id')->all() ?: [Program::first()->id],
        'password' => 'AdminSet123!',
    ])->assertSessionHasNoErrors();

    $head->refresh();
    expect($head->already_updated_password)->toBeTrue()->and($head->already_updated_profile)->toBeTrue();
    $this->actingAs($head)->get(route('dashboard'))->assertOk();
});

it('makes the accounts the administrator adds set up their account', function () {
    $admin = User::where('email', 'admin@campustrack.test')->first();

    $this->actingAs($admin)->post(route('admin.users.store'), [
        'id_number' => 'EMP-8888', 'first_name' => 'New', 'last_name' => 'Organizer', 'email' => 'new.head@example.com', 'password' => 'Temporary123!',
        'role' => 'Program Head', 'program_ids' => [Program::first()->id],
    ])->assertSessionHasNoErrors();

    expect(User::where('email', 'new.head@example.com')->first()->needsAccountSetup())->toBeTrue();
});

it('never asks the administrator or the activity organizer to set up their account', function () {
    foreach (['admin@campustrack.test', 'organizer@campustrack.test'] as $email) {
        $user = User::where('email', $email)->first();
        $user->update(['already_updated_profile' => false, 'already_updated_password' => false]);

        expect($user->fresh()->needsAccountSetup())->toBeFalse();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->actingAs($user)->get(route('account.setup'))->assertRedirect(route('dashboard'));
    }
});

it('lets a new program head upload their profile picture on the setup page', function () {
    Storage::fake('local');
    $head = User::factory()->needsSetup()->programHead()->create();

    $this->actingAs($head)->postJson(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('me.jpg', 300, 300)])
        ->assertOk()
        ->assertJsonPath('message', 'Profile picture updated.');

    expect($head->fresh()->profile->avatar)->not->toBeNull();
});
