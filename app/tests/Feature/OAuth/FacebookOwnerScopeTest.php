<?php

use App\Models\User;
use App\Services\OAuth\Drivers\FacebookDriver;

it('requests read_insights only for the app owner', function () {
    $driver = new FacebookDriver;

    $this->actingAs(User::factory()->create(['email' => 'someone@example.com']));
    expect($driver->getAuthUrl('state-1'))->not->toContain('read_insights');

    $this->actingAs(User::factory()->appOwner()->create());
    expect($driver->getAuthUrl('state-2'))->toContain('read_insights');
});

it('keeps the unapproved scopes out of the mandatory list', function () {
    // ensureScopesGranted() diffs the grant against config('services.facebook.scopes')
    // and throws on anything missing, so a scope listed there is mandatory at
    // connect. An unapproved one would fail every customer's connect outright.
    expect(config('services.facebook.scopes'))->not->toContain('read_insights');
});

it('requests the approved scopes for every user', function () {
    $driver = new FacebookDriver;

    $this->actingAs(User::factory()->create(['email' => 'someone@example.com']));

    expect($driver->getAuthUrl('state-1'))
        ->toContain('pages_manage_engagement')
        ->toContain('pages_manage_metadata');
});
