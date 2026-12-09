<?php

use App\Enums\MediaUploadSessionStatus;
use App\Models\MediaUploadSession;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['filesystems.disks.s3.url' => 'https://s3.test']);
    Storage::forgetDisk('s3');
});

it('renders the upload page for a pending session without web auth', function () {
    $session = MediaUploadSession::factory()->create();

    $this->get("/uploads/{$session->id}")
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('uploads/show')
            ->where('session.token', $session->id)
            ->where('session.status', 'pending')
            ->where('session.is_pending', true)
            ->where('session.is_expired', false)
        );
});

it('returns a presigned upload url scoped to the session user', function () {
    $session = MediaUploadSession::factory()->create();

    $response = $this->postJson("/uploads/{$session->id}/sign", ['mime' => 'image/jpeg'])
        ->assertOk()
        ->assertJsonStructure(['upload_url', 'url', 'path', 'expires_at']);

    expect($response->json('path'))->toStartWith("uploads/{$session->user_id}/");
});

it('rejects disallowed mimes when signing', function () {
    $session = MediaUploadSession::factory()->create();

    $this->postJson("/uploads/{$session->id}/sign", ['mime' => 'image/gif'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mime');
});

it('appends an item to the session', function () {
    $session = MediaUploadSession::factory()->create();
    $url = "https://s3.test/uploads/{$session->user_id}/file.jpg";

    $this->postJson("/uploads/{$session->id}/append", [
        'url' => $url,
        'type' => 'image',
    ])->assertOk();

    expect($session->fresh()->items)->toBe([
        ['url' => $url, 'type' => 'image'],
    ]);
});

it('stores the original filename on appended items when provided', function () {
    $session = MediaUploadSession::factory()->create();
    $url = "https://s3.test/uploads/{$session->user_id}/file.jpg";

    $this->postJson("/uploads/{$session->id}/append", [
        'url' => $url,
        'type' => 'image',
        'name' => 'team offsite.jpg',
    ])->assertOk();

    expect($session->fresh()->items)->toBe([
        ['url' => $url, 'type' => 'image', 'name' => 'team offsite.jpg'],
    ]);
});

it('rejects an append url that does not belong to the session user', function () {
    $session = MediaUploadSession::factory()->create();

    $this->postJson("/uploads/{$session->id}/append", [
        'url' => 'https://s3.test/uploads/9999/file.jpg',
        'type' => 'image',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('url');

    expect($session->fresh()->items)->toBe([]);
});

it('removes an item from the session', function () {
    $session = MediaUploadSession::factory()->create([
        'items' => [
            ['url' => 'https://s3.test/uploads/'.($u = 1).'/a.jpg', 'type' => 'image'],
            ['url' => 'https://s3.test/uploads/'.$u.'/b.jpg', 'type' => 'image'],
        ],
    ]);

    $this->postJson("/uploads/{$session->id}/remove", [
        'url' => "https://s3.test/uploads/{$u}/a.jpg",
    ])->assertOk();

    expect($session->fresh()->items)->toBe([
        ['url' => "https://s3.test/uploads/{$u}/b.jpg", 'type' => 'image'],
    ]);
});

it('rejects removing a url not in the session', function () {
    $session = MediaUploadSession::factory()->create();

    $this->postJson("/uploads/{$session->id}/remove", [
        'url' => 'https://s3.test/uploads/1/missing.jpg',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('url');
});

it('marks the session as completed', function () {
    $session = MediaUploadSession::factory()->create();

    $this->postJson("/uploads/{$session->id}/complete")
        ->assertOk()
        ->assertJson(['status' => 'completed']);

    $fresh = $session->fresh();
    expect($fresh->status)->toBe(MediaUploadSessionStatus::Completed)
        ->and($fresh->completed_at)->not->toBeNull();
});

it('rejects mutations on a completed session', function () {
    $session = MediaUploadSession::factory()->completed()->create();

    $this->postJson("/uploads/{$session->id}/sign", ['mime' => 'image/jpeg'])->assertStatus(410);
    $this->postJson("/uploads/{$session->id}/append", [
        'url' => "https://s3.test/uploads/{$session->user_id}/file.jpg",
        'type' => 'image',
    ])->assertStatus(410);
    $this->postJson("/uploads/{$session->id}/remove", [
        'url' => "https://s3.test/uploads/{$session->user_id}/file.jpg",
    ])->assertStatus(410);
    $this->postJson("/uploads/{$session->id}/complete")->assertStatus(410);
});

it('rejects mutations on an expired session', function () {
    $session = MediaUploadSession::factory()->expired()->create();

    $this->postJson("/uploads/{$session->id}/sign", ['mime' => 'image/jpeg'])->assertStatus(410);
});

it('returns 404 for an unknown session token', function () {
    User::factory()->create();

    $this->get('/uploads/01HZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();
});

it('rejects an append url that traverses out of the user prefix', function () {
    $session = MediaUploadSession::factory()->create();

    $this->postJson("/uploads/{$session->id}/append", [
        'url' => "https://s3.test/uploads/{$session->user_id}/../../logos/victim.png",
        'type' => 'image',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('url');

    expect($session->fresh()->items)->toBe([]);
});

it('rejects an append url that only mentions the user prefix off the bucket', function () {
    $session = MediaUploadSession::factory()->create();

    $this->postJson("/uploads/{$session->id}/append", [
        'url' => "https://evil.test/uploads/{$session->user_id}/file.jpg",
        'type' => 'image',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('url');
});

it('deletes the uploaded object when an item is removed', function () {
    Storage::fake('s3', ['url' => 'https://s3.test']);
    $session = MediaUploadSession::factory()->create();
    $path = "uploads/{$session->user_id}/a.jpg";
    Storage::disk('s3')->put($path, 'x');

    $session->update(['items' => [['url' => "https://s3.test/{$path}", 'type' => 'image']]]);

    $this->postJson("/uploads/{$session->id}/remove", ['url' => "https://s3.test/{$path}"])->assertOk();

    Storage::disk('s3')->assertMissing($path);
});

it('never deletes outside the user prefix on remove, even for a stored traversal url', function () {
    Storage::fake('s3', ['url' => 'https://s3.test']);
    $session = MediaUploadSession::factory()->create();
    Storage::disk('s3')->put('logos/victim.png', 'x');
    $url = "https://s3.test/uploads/{$session->user_id}/../../logos/victim.png";

    $session->update(['items' => [['url' => $url, 'type' => 'image']]]);

    $this->postJson("/uploads/{$session->id}/remove", ['url' => $url])->assertOk();

    Storage::disk('s3')->assertExists('logos/victim.png');
    expect($session->fresh()->items)->toBe([]);
});
