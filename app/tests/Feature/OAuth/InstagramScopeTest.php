<?php

use App\Models\User;
use App\Services\OAuth\Drivers\InstagramDriver;

it('requests instagram_business_manage_comments for every user', function () {
    $driver = new InstagramDriver;

    $this->actingAs(User::factory()->create(['email' => 'someone@example.com']));
    expect($driver->getAuthUrl('state-1'))->toContain('instagram_business_manage_comments');

    $this->actingAs(User::factory()->appOwner()->create());
    expect($driver->getAuthUrl('state-2'))->toContain('instagram_business_manage_comments');
});
