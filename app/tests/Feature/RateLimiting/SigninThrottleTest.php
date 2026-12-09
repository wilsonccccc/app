<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
});

it('throttles signin after 5 attempts for the same email + ip', function () {
    User::factory()->create(['email' => 'jane@example.com']);

    for ($i = 0; $i < 5; $i++) {
        $this->post('/signin', [
            'email' => 'jane@example.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    $this->post('/signin', [
        'email' => 'jane@example.com',
        'password' => 'wrong-password',
    ])->assertTooManyRequests();
});

it('does not throttle a different email from the same ip below the global limit', function () {
    User::factory()->create(['email' => 'a@example.com']);
    User::factory()->create(['email' => 'b@example.com']);

    for ($i = 0; $i < 5; $i++) {
        $this->post('/signin', [
            'email' => 'a@example.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    $this->post('/signin', [
        'email' => 'b@example.com',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');
});

it('throttles after 20 attempts from the same ip across many emails', function () {
    for ($i = 0; $i < 20; $i++) {
        $this->post('/signin', [
            'email' => "user{$i}@example.com",
            'password' => 'wrong-password',
        ]);
    }

    $this->post('/signin', [
        'email' => 'user21@example.com',
        'password' => 'wrong-password',
    ])->assertTooManyRequests();
});
