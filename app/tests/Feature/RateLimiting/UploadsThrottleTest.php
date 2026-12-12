<?php

use App\Models\MediaUploadSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Cache::flush();
    config(['filesystems.disks.s3.url' => 'https://s3.test']);
    Storage::forgetDisk('s3');
});

it('throttles an upload link after 120 requests and leaves other links alone', function () {
    $session = MediaUploadSession::factory()->create();
    $otherSession = MediaUploadSession::factory()->create();

    for ($i = 0; $i < 120; $i++) {
        $this->postJson("/uploads/{$session->id}/sign", ['mime' => 'image/jpeg'])->assertOk();
    }

    $this->postJson("/uploads/{$session->id}/sign", ['mime' => 'image/jpeg'])->assertTooManyRequests();
    $this->get("/uploads/{$session->id}")->assertTooManyRequests();

    $this->postJson("/uploads/{$otherSession->id}/sign", ['mime' => 'image/jpeg'])->assertOk();
});

it('throttles upload links after 300 requests from the same ip', function () {
    $sessions = MediaUploadSession::factory()->count(3)->create();

    foreach ($sessions as $session) {
        for ($i = 0; $i < 100; $i++) {
            $this->postJson("/uploads/{$session->id}/sign", ['mime' => 'image/jpeg'])->assertOk();
        }
    }

    $this->postJson('/uploads/'.MediaUploadSession::factory()->create()->id.'/sign', ['mime' => 'image/jpeg'])
        ->assertTooManyRequests();
});
