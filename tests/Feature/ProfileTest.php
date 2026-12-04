<?php

use App\Models\User;
use Database\Seeders\RoleSeeder;

// The profile pages belong to participants.
function participant(): User
{
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create();
    $user->addRole('Participant');

    return $user;
}

test('profile page is displayed', function () {
    $user = participant();

    $response = $this
        ->actingAs($user)
        ->get('/profile');

    $response->assertOk();
});

// The profile is a view: only the profile picture is changed there (CampusTrackPagesTest), plus the password.
test('profile details cannot be edited from the profile', function () {
    $user = participant();

    $this->actingAs($user)
        ->patch('/profile', ['name' => 'Test User', 'email' => 'test@example.com'])
        ->assertStatus(405);

    $user->refresh();
    $this->assertNotSame('Test User', $user->name);
    $this->assertNotSame('test@example.com', $user->email);
});

test('the account cannot be deleted from the profile', function () {
    $user = participant();

    $this->actingAs($user)
        ->delete('/profile', ['password' => 'password'])
        ->assertStatus(405);

    $this->assertAuthenticated();
    $this->assertNotNull($user->fresh());
});
