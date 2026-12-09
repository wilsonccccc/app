<?php

use App\Enums\ScheduledCommentStatus;
use App\Models\Account;
use App\Models\Post;
use App\Models\ScheduledComment;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

it('creates a scheduled comment alongside the post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->threads()->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'Main post'],
            ]],
            'comment' => ['content' => 'Get the guide: https://example.com', 'delay_minutes' => 45],
        ])
        ->assertCreated();

    $post = Post::whereNull('parent_id')->where('content', 'Main post')->first();

    expect($post->scheduledComments)->toHaveCount(1);

    $comment = $post->scheduledComments->first();

    expect($comment->content)->toBe('Get the guide: https://example.com')
        ->and($comment->delay_minutes)->toBe(45)
        ->and($comment->status)->toBe(ScheduledCommentStatus::Pending);
});

it('skips the comment for a platform not rolled out to the user without failing the post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->linkedin()->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'linkedin',
                'main' => ['content' => 'LI post'],
            ]],
            'comment' => ['content' => 'Link', 'delay_minutes' => 45],
        ])
        ->assertCreated();

    expect(Post::whereNull('parent_id')->where('content', 'LI post')->exists())->toBeTrue()
        ->and(ScheduledComment::count())->toBe(0);
});

it('creates the comment for an instagram account', function () {
    Storage::fake('s3');
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->instagram()->create();
    $path = "uploads/{$space->user->id}/scheduled-comment-instagram.jpg";
    Storage::disk('s3')->put($path, fakeJpeg(1080, 1080));

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'instagram',
                'main' => [
                    'content' => 'IG post',
                    'media' => [['url' => Storage::disk('s3')->url($path), 'type' => 'image']],
                ],
            ]],
            'comment' => ['content' => 'Link in comment', 'delay_minutes' => 45],
        ])
        ->assertCreated();

    expect(ScheduledComment::count())->toBe(1)
        ->and(ScheduledComment::first()->account_id)->toBe($account->id);
});

it('creates the comment for a facebook account', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->facebook()->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'facebook',
                'main' => ['content' => 'FB post'],
            ]],
            'comment' => ['content' => 'Link in comment', 'delay_minutes' => 45],
        ])
        ->assertCreated();

    expect(ScheduledComment::count())->toBe(1)
        ->and(ScheduledComment::first()->account_id)->toBe($account->id);
});

it('creates the comment for a gated platform owned by the app owner', function () {
    $space = Space::factory()->for(User::factory()->appOwner())->create();
    $account = Account::factory()->for($space)->linkedin()->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'linkedin',
                'main' => ['content' => 'LI post'],
            ]],
            'comment' => ['content' => 'Link in comment', 'delay_minutes' => 45],
        ])
        ->assertCreated();

    expect(ScheduledComment::count())->toBe(1)
        ->and(ScheduledComment::first()->account_id)->toBe($account->id);
});

it('stores the comment only for supported accounts in a mixed selection', function () {
    Storage::fake('s3');
    $space = Space::factory()->create();
    $threads = Account::factory()->for($space)->threads()->create();
    $tiktok = Account::factory()->for($space)->tiktok()->create();
    $path = "uploads/{$space->user->id}/scheduled-comment-tiktok.jpg";
    Storage::disk('s3')->put($path, fakeJpeg(1080, 1080));

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $threads->id,
                    'social' => 'threads',
                    'main' => ['content' => 'Cross post'],
                ],
                [
                    'account_id' => $tiktok->id,
                    'social' => 'tiktok',
                    'main' => [
                        'content' => 'Cross post',
                        'media' => [['url' => Storage::disk('s3')->url($path), 'type' => 'image']],
                    ],
                ],
            ],
            'comment' => ['content' => 'CTA link', 'delay_minutes' => 45],
        ])
        ->assertCreated();

    expect(ScheduledComment::count())->toBe(1);

    $comment = ScheduledComment::first();

    expect($comment->account_id)->toBe($threads->id)
        ->and($comment->post->account_id)->toBe($threads->id);
});

it('cancels a scheduled comment', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->threads()->create();
    $post = Post::factory()->for($space->user)->for($account)->published()->create([
        'metadata' => ['platform_id' => 'p1'],
    ]);
    $comment = ScheduledComment::factory()->scheduled()->create([
        'post_id' => $post->id,
        'account_id' => $account->id,
        'user_id' => $space->user->id,
    ]);

    $this->actingAs($space->user)
        ->deleteJson("/api/spaces/{$space->id}/comments/{$comment->id}")
        ->assertSuccessful();

    expect($comment->fresh()->status)->toBe(ScheduledCommentStatus::Cancelled);
});

it('updates a scheduled comment content and delay', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->threads()->create();
    $post = Post::factory()->for($space->user)->for($account)->create();
    $comment = ScheduledComment::factory()->create([
        'post_id' => $post->id,
        'account_id' => $account->id,
        'user_id' => $space->user->id,
    ]);

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/comments/{$comment->id}", [
            'content' => 'Updated link',
            'delay_minutes' => 60,
        ])
        ->assertSuccessful();

    expect($comment->fresh()->content)->toBe('Updated link')
        ->and($comment->fresh()->delay_minutes)->toBe(60);
});

it('adds a comment to an existing post via the dedicated endpoint', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->threads()->create();
    $post = Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts/{$post->id}/comment", [
            'content' => 'Added later',
            'delay_minutes' => 30,
        ])
        ->assertSuccessful();

    expect($post->fresh()->scheduledComments)->toHaveCount(1)
        ->and($post->fresh()->scheduledComments->first()->content)->toBe('Added later');
});

it('rejects adding a comment to a post on a platform not rolled out to the user', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->linkedin()->create();
    $post = Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts/{$post->id}/comment", [
            'content' => 'nope',
            'delay_minutes' => 30,
        ])
        ->assertStatus(422);

    expect($post->fresh()->scheduledComments)->toHaveCount(0);
});

it('adds a comment to an instagram post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->instagram()->create();
    $post = Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts/{$post->id}/comment", [
            'content' => 'IG follow-up',
            'delay_minutes' => 30,
        ])
        ->assertSuccessful();

    expect($post->fresh()->scheduledComments)->toHaveCount(1)
        ->and($post->fresh()->scheduledComments->first()->content)->toBe('IG follow-up');
});

it('allows a longer follow-up comment on instagram than on threads', function () {
    $space = Space::factory()->create();
    $instagram = Account::factory()->for($space)->instagram()->create();
    $threads = Account::factory()->for($space)->threads()->create();

    $igPost = Post::factory()->for($space->user)->for($instagram)->create();
    $threadsPost = Post::factory()->for($space->user)->for($threads)->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts/{$igPost->id}/comment", [
            'content' => str_repeat('a', 2200),
            'delay_minutes' => 30,
        ])
        ->assertSuccessful();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts/{$threadsPost->id}/comment", [
            'content' => str_repeat('a', 501),
            'delay_minutes' => 30,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('content');
});
