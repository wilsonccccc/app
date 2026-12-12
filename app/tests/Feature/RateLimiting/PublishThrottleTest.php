<?php

use App\Models\Account;
use App\Models\InboxComment;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Cache::flush();
    Queue::fake();
});

it('allows 30 post creations per user before throttling and isolates other users', function () {
    // Keep the monthly Free quota from masking the per-minute request limit.
    $space = Space::factory()->for(User::factory()->gifted())->create();
    $account = Account::factory()->for($space)->threads()->create();
    $otherSpace = Space::factory()->create();
    $otherAccount = Account::factory()->for($otherSpace)->threads()->create();
    $payloadFor = fn (Space $s, Account $a) => [
        'at' => now()->addHour()->getTimestampMs(),
        'is_draft' => false,
        'space_id' => $s->id,
        'items' => [[
            'account_id' => $a->id,
            'social' => 'threads',
            'main' => ['content' => 'Threads post'],
        ]],
    ];

    for ($i = 0; $i < 30; $i++) {
        $this->actingAs($space->user, 'sanctum')
            ->postJson("/api/spaces/{$space->id}/posts", $payloadFor($space, $account))
            ->assertCreated();
    }

    $this->actingAs($space->user, 'sanctum')
        ->postJson("/api/spaces/{$space->id}/posts", $payloadFor($space, $account))
        ->assertTooManyRequests();

    $this->actingAs($otherSpace->user, 'sanctum')
        ->postJson("/api/spaces/{$otherSpace->id}/posts", $payloadFor($otherSpace, $otherAccount))
        ->assertCreated();
});

it('counts inbox replies against the publish limit', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->threads()->create();
    $comment = InboxComment::factory()->for($account)->create();

    for ($i = 0; $i < 30; $i++) {
        $this->actingAs($space->user)
            ->postJson("/spaces/{$space->id}/inbox/{$comment->id}/reply", ['content' => 'Thanks!'])
            ->assertSuccessful();
    }

    $this->actingAs($space->user)
        ->postJson("/spaces/{$space->id}/inbox/{$comment->id}/reply", ['content' => 'Thanks!'])
        ->assertTooManyRequests();

    // A retry is another send, so it is refused out of the same budget.
    $this->actingAs($space->user)
        ->postJson("/spaces/{$space->id}/inbox/replies/1/retry")
        ->assertTooManyRequests();
});
