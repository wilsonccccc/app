<?php

use App\Models\User;
use App\Services\OAuth\Drivers\ThreadsDriver;

it('requests threads_read_replies for every user', function () {
    $driver = new ThreadsDriver;

    $this->actingAs(User::factory()->create(['email' => 'someone@example.com']));
    expect($driver->getAuthUrl('state-1'))->toContain('threads_read_replies');
});
