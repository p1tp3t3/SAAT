<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('login screen can be rendered', function () {
    $response = $this->get('/login');

    $response->assertStatus(200);
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    // the sign-in page shows the "Signed in" message first, then opens the dashboard
    $this->assertAuthenticated();
    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login')->where('signedIn.redirect', route('dashboard', absolute: false)));
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/logout');

    $this->assertGuest();
    $response->assertRedirect('/');
});

test('users can sign in with their ID number instead of their email', function () {
    $user = User::factory()->create(['id_number' => '2026-55555']);

    $this->post('/login', ['email' => '2026-55555', 'password' => 'wrong-password'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->post('/login', ['email' => ' 2026-55555 ', 'password' => 'password'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($user);
});
