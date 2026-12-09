<?php

use App\Enums\InboxCommentStatus;
use App\Models\Account;
use App\Models\InboxComment;
use App\Models\Space;

/**
 * `inbox_unanswered` is a shared prop, so it rides along on every page — the
 * sidebar badge is on screen whether or not the inbox is. These assert it
 * against /posts precisely to prove that.
 */
function unansweredProp(Space $space): int
{
    $props = test()->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->viewData('page')['props'];

    return $props['inbox_unanswered'];
}

it('counts the conversations still waiting on a reply', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->threads()->create();

    InboxComment::factory()->count(3)->for($account)->create();

    expect(unansweredProp($space))->toBe(3);
});

it('stops counting a conversation once it is replied to or ignored', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->threads()->create();

    InboxComment::factory()->for($account)->create();
    InboxComment::factory()->for($account)->create(['status' => InboxCommentStatus::Replied]);
    InboxComment::factory()->for($account)->create(['status' => InboxCommentStatus::Archived]);

    expect(unansweredProp($space))->toBe(1);
});

/**
 * The badge counts conversations, not comments — the same rule the inbox list
 * itself follows, so the number always matches the rows you land on.
 */
it('counts a thread once, not once per comment', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->threads()->create();

    $lead = InboxComment::factory()->for($account)->create([
        'remote_created_at' => now()->subHour(),
    ]);

    InboxComment::factory()->for($account)->inThread($lead->thread_root_remote_id)->create([
        'remote_created_at' => now(),
    ]);
    InboxComment::factory()->for($account)->ownedByMe()
        ->inThread($lead->thread_root_remote_id)->create([
            'remote_created_at' => now(),
        ]);

    expect(unansweredProp($space))->toBe(1);
});

it('ignores comments on another space', function () {
    $space = Space::factory()->create();
    $otherAccount = Account::factory()->threads()->create(); // different space

    InboxComment::factory()->count(2)->for($otherAccount)->create();

    expect(unansweredProp($space))->toBe(0);
});
