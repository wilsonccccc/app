<?php

use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
});

it('throttles signup after 3 attempts from the same ip', function () {
    for ($i = 0; $i < 3; $i++) {
        $this->post('/signup', [
            'name' => 'Test User',
            'email' => "user{$i}@example.com",
            'password' => 'password123',
        ]);
    }

    $this->post('/signup', [
        'name' => 'Test User',
        'email' => 'user4@example.com',
        'password' => 'password123',
    ])->assertTooManyRequests();
});
