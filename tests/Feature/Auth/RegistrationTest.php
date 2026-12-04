<?php

test('self-registration is disabled', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'password', 'password_confirmation' => 'password'])->assertNotFound();
    $this->assertGuest();
});

test('the login page has no sign up link', function () {
    expect(file_get_contents(resource_path('js/Pages/Auth/Login.jsx')))->not->toContain("route('register')");
});
