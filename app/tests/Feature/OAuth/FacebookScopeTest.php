<?php

use App\Models\User;
use App\Services\OAuth\Drivers\FacebookDriver;

it('never requests read_insights, which the app does not hold', function () {
    $driver = new FacebookDriver;

    foreach ([User::factory()->create(), User::factory()->admin()->create()] as $user) {
        $this->actingAs($user);

        expect($driver->getAuthUrl('state-1'))->not->toContain('read_insights');
    }
});

it('requests the approved scopes for every user', function () {
    $driver = new FacebookDriver;

    $this->actingAs(User::factory()->create(['email' => 'someone@example.com']));

    expect($driver->getAuthUrl('state-1'))
        ->toContain('pages_manage_engagement')
        ->toContain('pages_manage_metadata');
});
