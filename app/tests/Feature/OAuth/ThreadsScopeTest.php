<?php

use App\Models\User;
use App\Services\OAuth\Drivers\ThreadsDriver;

it('requests threads_read_replies for every user', function () {
    $driver = new ThreadsDriver;

    $this->actingAs(User::factory()->create(['email' => 'someone@example.com']));
    expect($driver->getAuthUrl('state-1'))->toContain('threads_read_replies');

    $this->actingAs(User::factory()->appOwner()->create());
    expect($driver->getAuthUrl('state-2'))->toContain('threads_read_replies');
});

it('exposes the app owner flag on the user', function () {
    expect(User::factory()->appOwner()->create()->isAppOwner())->toBeTrue()
        ->and(User::factory()->create(['email' => 'nope@example.com'])->isAppOwner())->toBeFalse();
});
