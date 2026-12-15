<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it('blocks GET /register', function () {
    $response = $this->get('/register');

    expect($response->status())->toBeIn([404, 405]);
    expect(Route::has('register'))->toBeFalse();
});

it('blocks POST /register and does not create a user', function () {
    $response = $this->post('/register', [
        'name' => 'Unauthorized User',
        'email' => 'unauthorized@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    expect($response->status())->toBeIn([404, 405]);
    $this->assertGuest();
    $this->assertDatabaseCount('users', 0);
});

it('does not expose registration links on welcome or login pages', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('welcome'))
        ->assertDontSee('/register');

    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/login'))
        ->assertDontSee('/register');
});
