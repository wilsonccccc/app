<?php

use App\Models\Account;
use App\Models\Media;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;

it('uploader can view their own media', function () {
    $media = Media::factory()->create();

    expect($media->user->can('view', $media))->toBeTrue();
});

it('teammate can view media attached to a post in a shared space', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['joined_at' => now()]);
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($account)->create(['user_id' => $space->user_id]);
    $media = Media::factory()->create(['user_id' => $space->user_id, 'post_id' => $post->id]);

    expect($member->can('view', $media))->toBeTrue();
});

it('outsider cannot view media not attached to a shared space', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($account)->create(['user_id' => $space->user_id]);
    $media = Media::factory()->create(['user_id' => $space->user_id, 'post_id' => $post->id]);
    $outsider = User::factory()->create();

    expect($outsider->can('view', $media))->toBeFalse();
});

it('unattached media is only viewable by uploader', function () {
    $media = Media::factory()->create();
    $other = User::factory()->create();

    expect($other->can('view', $media))->toBeFalse();
});
