<?php

use App\Models\User;

it('returns a presigned upload URL for a valid mime', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->postJson('/api/media/sign', ['mime' => 'image/jpeg'])
        ->assertOk()
        ->assertJsonStructure(['upload_url', 'url', 'path', 'expires_at']);

    $body = $response->json();

    expect($body['path'])->toStartWith("uploads/{$user->id}/")
        ->and($body['path'])->toEndWith('.jpg')
        ->and($body['upload_url'])->toContain('X-Amz-Signature')
        ->and($body['url'])->toContain($body['path'])
        ->and(strtotime($body['expires_at']))->toBeGreaterThan(time());
});

it('rejects disallowed mime types', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/media/sign', ['mime' => 'image/gif'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mime');
});

it('requires a mime', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/media/sign', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mime');
});

it('returns 401 for unauthenticated requests', function () {
    $this->postJson('/api/media/sign', ['mime' => 'image/jpeg'])->assertUnauthorized();
});

it('uses a sensible extension per mime', function () {
    $user = User::factory()->create();

    $cases = [
        'image/png' => '.png',
        'image/webp' => '.webp',
        'video/mp4' => '.mp4',
        'video/quicktime' => '.mov',
    ];

    foreach ($cases as $mime => $extension) {
        $path = $this->actingAs($user)
            ->postJson('/api/media/sign', ['mime' => $mime])
            ->assertOk()
            ->json('path');

        expect($path)->toEndWith($extension);
    }
});
