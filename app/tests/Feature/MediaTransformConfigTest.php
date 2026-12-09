<?php

use App\Models\Space;

it('shares the cloudflare image transform config with the frontend', function () {
    config()->set('media.transform.enabled', true);
    config()->set('filesystems.disks.s3.url', 'https://cdn.example.com');

    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('media.transform', true)
            ->where('media.host', 'https://cdn.example.com')
        );
});

it('defaults the media transform flag to disabled', function () {
    config()->set('media.transform.enabled', false);

    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('media.transform', false));
});
