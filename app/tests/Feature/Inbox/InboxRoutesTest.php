<?php

use App\Enums\CommentReplyStatus;
use App\Enums\InboxCommentStatus;
use App\Jobs\PublishCommentReply;
use App\Models\Account;
use App\Models\CommentReply;
use App\Models\InboxComment;
use App\Models\Media;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;

/**
 * A space belonging to an ordinary customer. The inbox carries no app-owner
 * gate, so the whole suite runs as one — reaching it needs nothing but `view`
 * on the space, and mutating it nothing but `editPosts`.
 */
function inboxSpace(): Space
{
    return Space::factory()->create();
}

it('opens the inbox for an ordinary space owner', function () {
    $space = inboxSpace();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox')
        ->assertOk();
});

it('shows a queued reply failure on the next page refresh', function () {
    Mail::fake();

    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();
    $comment = InboxComment::factory()->for($account)->create();
    $reply = CommentReply::factory()->create([
        'inbox_comment_id' => $comment->id,
        'account_id' => $account->id,
        'status' => CommentReplyStatus::Processing,
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/inbox/{$comment->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('selected.thread.0.status', CommentReplyStatus::Processing->value)
            ->where('selected.thread.0.error', null)
        );

    (new PublishCommentReply($reply))->failed(new RuntimeException('Reply could not publish.'));

    $this->get("/inbox/{$comment->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('selected.thread.0.status', CommentReplyStatus::Error->value)
            ->where('selected.thread.0.error', 'Reply could not publish.')
        );
});

it('lets a member who can edit posts reply', function () {
    Bus::fake();

    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();
    $comment = InboxComment::factory()->for($account)->create();

    $member = User::factory()->create();
    $space->members()->attach($member->id, [
        'permissions' => ['edit_posts'],
        'joined_at' => now(),
    ]);

    $this->actingAs($member)
        ->postJson("/spaces/{$space->id}/inbox/{$comment->id}/reply", ['content' => 'On it!'])
        ->assertSuccessful();

    Bus::assertDispatched(PublishCommentReply::class);
});

it('renders the inbox with scoped comments', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();
    InboxComment::factory()->for($account)->create(['content' => 'Hello there']);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('inbox')
            ->where('supported', ['threads', 'instagram', 'facebook'])
            ->where('has_capable_account', true)
            ->where('filters.tab', 'unanswered')
            ->loadDeferredProps(fn ($reload) => $reload->has('comments.data', 1))
        );
});

it('ships the post permalink and thumbnail on the opened conversation, not on list rows', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    $post = Post::factory()->for($account)->create([
        'content' => 'New drop: Ethiopia Guji.',
        'metadata' => ['permalink' => 'https://www.threads.net/@brand/post/abc'],
    ]);
    Media::factory()->for($post)->create(['metadata' => ['source_url' => 'https://cdn.test/guji.jpg']]);

    $lead = InboxComment::factory()->for($account)->create(['post_id' => $post->id]);

    // Opened conversation: enriched post with permalink + thumbnail.
    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/inbox/{$lead->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('selected.post.permalink', 'https://www.threads.net/@brand/post/abc')
            ->where('selected.post.media.url', 'https://cdn.test/guji.jpg')
            ->where('selected.post.media.type', 'image')
        );

    // List rows don't render the post, so they don't ship it.
    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
            ->has('comments.data', 1)
            ->missing('comments.data.0.post')
        ));
});

it('paginates the list at 20 per page', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();
    InboxComment::factory()->for($account)->count(25)->create();

    // Page 1: a full page, and the paginator reports a second page.
    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
            ->has('comments.data', 20)
            ->where('comments.meta.current_page', 1)
            ->where('comments.meta.last_page', 2)
            ->where('comments.meta.total', 25)
        ));

    // Page 2: the remainder.
    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox?page=2')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
            ->has('comments.data', 5)
            ->where('comments.meta.current_page', 2)
        ));
});

it('reports no comment-capable account when none is connected', function () {
    $space = inboxSpace();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('has_capable_account', false));
});

it('shows a reply made outside the app in the conversation thread', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    $lead = InboxComment::factory()->for($account)->create(['remote_comment_id' => 'c-1']);
    InboxComment::factory()->for($account)->ownedByMe()->inThread('c-1')->create([
        'remote_comment_id' => 'r-1',
        'content' => 'Replied directly on Threads',
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/inbox/{$lead->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('inbox')
            ->where('selected.thread.0.content', 'Replied directly on Threads')
            ->where('selected.thread.0.direction', 'outgoing')
        );
});

it('keeps the turns off list rows so only the opened conversation ships them', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'lean-1',
        'content' => 'first message',
        'remote_created_at' => '2026-06-27T09:00:00+0000',
    ]);
    InboxComment::factory()->for($account)->ownedByMe()->inThread('lean-1')->create([
        'remote_comment_id' => 'lean-mine',
        'content' => 'our answer',
        'remote_created_at' => '2026-06-27T09:05:00+0000',
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
            ->has('comments.data', 1)
            // The row draws a preview, so it gets the preview — not the turns.
            ->missing('comments.data.0.thread')
            ->where('comments.data.0.last_message.content', 'our answer')
            ->where('comments.data.0.last_message.is_owned', true)
        ));
});

it('does not duplicate an in-app reply echoed back as an owned comment', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    $comment = InboxComment::factory()->for($account)->create(['remote_comment_id' => 'c-2']);
    CommentReply::factory()->create([
        'inbox_comment_id' => $comment->id,
        'account_id' => $account->id,
        'status' => CommentReplyStatus::Published,
        'metadata' => ['platform_id' => 'echo-1'],
    ]);
    InboxComment::factory()->for($account)->ownedByMe()->inThread('c-2')->create([
        'remote_comment_id' => 'echo-1',
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/inbox/{$comment->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            // The echoed owned comment appears once; the matching in-app reply is deduped.
            ->has('selected.thread', 1)
            ->where('selected.thread.0.direction', 'outgoing')
        );
});

it('groups a back-and-forth into a single inbox row carrying the whole thread', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    $lead = InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'root-1',
        'content' => 'first message',
        'remote_created_at' => '2026-06-27T09:00:00+0000',
    ]);
    InboxComment::factory()->for($account)->ownedByMe()->inThread('root-1', 'root-1')->create([
        'remote_comment_id' => 'mine-1',
        'content' => 'our answer',
        'remote_created_at' => '2026-06-27T09:05:00+0000',
    ]);
    InboxComment::factory()->for($account)->inThread('root-1', 'mine-1')->create([
        'remote_comment_id' => 'fan-2',
        'content' => 'thanks back',
        'remote_created_at' => '2026-06-27T09:10:00+0000',
    ]);

    // The three turns collapse to one row, previewed by the newest…
    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
            ->has('comments.data', 1)
            ->where('comments.data.0.remote_comment_id', 'root-1')
            ->where('comments.data.0.last_message.content', 'thanks back')
        ));

    // …and the turns themselves arrive, in order, with the opened conversation.
    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/inbox/{$lead->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('selected.remote_comment_id', 'root-1')
            ->has('selected.thread', 2)
            ->where('selected.thread.0.direction', 'outgoing')
            ->where('selected.thread.1.direction', 'incoming')
        );
});

it('lists the first inbound reply when a conversation opens with our own comment', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    // Our own comment opens the thread (its structural root), so it is owned.
    InboxComment::factory()->for($account)->ownedByMe()->create([
        'remote_comment_id' => 'own-root',
        'remote_created_at' => '2026-06-27T08:00:00+0000',
    ]);
    InboxComment::factory()->for($account)->inThread('own-root', 'own-root')->create([
        'remote_comment_id' => 'fan-x',
        'content' => 'great post',
        'remote_created_at' => '2026-06-27T08:30:00+0000',
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
            ->has('comments.data', 1)
            ->where('comments.data.0.remote_comment_id', 'fan-x')
        ));
});

it('replies to the latest inbound turn so it threads on-platform', function () {
    Bus::fake();

    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    $root = InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'root-9',
        'remote_created_at' => '2026-06-27T09:00:00+0000',
    ]);
    InboxComment::factory()->for($account)->inThread('root-9', 'root-9')->create([
        'remote_comment_id' => 'fan-latest',
        'remote_created_at' => '2026-06-27T09:10:00+0000',
    ]);

    $this->actingAs($space->user)
        ->postJson("/spaces/{$space->id}/inbox/{$root->id}/reply", ['content' => 'hi again'])
        ->assertSuccessful();

    expect(CommentReply::sole()->reply_to_remote_id)->toBe('fan-latest');
});

it('queues a reply to an inbound comment', function () {
    Bus::fake();

    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();
    $comment = InboxComment::factory()->for($account)->create();

    $this->actingAs($space->user)
        ->postJson("/spaces/{$space->id}/inbox/{$comment->id}/reply", [
            'content' => 'Thanks for the kind words!',
        ])
        ->assertSuccessful();

    $reply = CommentReply::sole();
    expect($reply->inbox_comment_id)->toBe($comment->id)
        ->and($reply->reply_to_remote_id)->toBe($comment->remote_comment_id)
        ->and($reply->user_id)->toBe($space->user->id);

    Bus::assertDispatched(PublishCommentReply::class);
});

it('queues a reply to an instagram comment', function () {
    Bus::fake();

    $space = inboxSpace();
    $account = Account::factory()->for($space)->instagram()->create();
    $comment = InboxComment::factory()->for($account)->create();

    $this->actingAs($space->user)
        ->postJson("/spaces/{$space->id}/inbox/{$comment->id}/reply", [
            'content' => 'Appreciate it!',
        ])
        ->assertSuccessful();

    Bus::assertDispatched(PublishCommentReply::class);
});

it('queues a reply to a facebook comment', function () {
    Bus::fake();

    $space = inboxSpace();
    $account = Account::factory()->for($space)->facebook()->create();
    $comment = InboxComment::factory()->for($account)->create();

    $this->actingAs($space->user)
        ->postJson("/spaces/{$space->id}/inbox/{$comment->id}/reply", [
            'content' => 'Appreciate it!',
        ])
        ->assertSuccessful();

    Bus::assertDispatched(PublishCommentReply::class);
});

it('404s when the comment is not in the space', function () {
    Bus::fake();

    $spaceA = Space::factory()->create();
    $account = Account::factory()->for($spaceA)->threads()->create();
    $comment = InboxComment::factory()->for($account)->create();

    $spaceB = inboxSpace();

    $this->actingAs($spaceB->user)
        ->postJson("/spaces/{$spaceB->id}/inbox/{$comment->id}/reply", ['content' => 'hi'])
        ->assertNotFound();

    Bus::assertNotDispatched(PublishCommentReply::class);
});

it('403s for a member who cannot edit posts', function () {
    Bus::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->threads()->create();
    $comment = InboxComment::factory()->for($account)->create();

    // A read-only member: in the space, but without edit_posts.
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);

    $this->actingAs($member)
        ->postJson("/spaces/{$space->id}/inbox/{$comment->id}/reply", ['content' => 'hi'])
        ->assertForbidden();

    Bus::assertNotDispatched(PublishCommentReply::class);
});

it('422s when replying to a removed comment', function () {
    Bus::fake();

    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();
    $comment = InboxComment::factory()->for($account)->create(['removed_at' => now()]);

    $this->actingAs($space->user)
        ->postJson("/spaces/{$space->id}/inbox/{$comment->id}/reply", ['content' => 'hi'])
        ->assertStatus(422);

    Bus::assertNotDispatched(PublishCommentReply::class);
});

it('422s when the platform does not support replies', function () {
    Bus::fake();

    $space = inboxSpace();
    $account = Account::factory()->for($space)->tiktok()->create();
    $comment = InboxComment::factory()->for($account)->create();

    $this->actingAs($space->user)
        ->postJson("/spaces/{$space->id}/inbox/{$comment->id}/reply", ['content' => 'hi'])
        ->assertStatus(422);

    Bus::assertNotDispatched(PublishCommentReply::class);
});

it('archives a comment', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();
    $comment = InboxComment::factory()->for($account)->create();

    $this->actingAs($space->user)
        ->patchJson("/spaces/{$space->id}/inbox/{$comment->id}", [
            'status' => InboxCommentStatus::Archived->value,
        ])
        ->assertSuccessful();

    expect($comment->fresh()->status)->toBe(InboxCommentStatus::Archived);
});

it('bulk archives selected comments scoped to the space', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();
    $a = InboxComment::factory()->for($account)->create();
    $b = InboxComment::factory()->for($account)->create();

    $otherSpace = Space::factory()->create();
    $otherAccount = Account::factory()->for($otherSpace)->threads()->create();
    $c = InboxComment::factory()->for($otherAccount)->create();

    $this->actingAs($space->user)
        ->patchJson("/spaces/{$space->id}/inbox/bulk", [
            'ids' => [$a->id, $b->id, $c->id],
            'status' => InboxCommentStatus::Archived->value,
        ])
        ->assertSuccessful();

    expect($a->fresh()->status)->toBe(InboxCommentStatus::Archived)
        ->and($b->fresh()->status)->toBe(InboxCommentStatus::Archived)
        ->and($c->fresh()->status)->toBe(InboxCommentStatus::Open);
});

it('deep links a conversation lead with its thread and derived tab', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    $lead = InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'dl-1',
        'status' => InboxCommentStatus::Archived,
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/inbox/{$lead->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('inbox')
            ->where('selected.id', $lead->id)
            ->has('selected.thread')
            ->where('filters.tab', 'archived')
        );
});

it('lets an explicit tab win over the derived one on a deep link', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    $lead = InboxComment::factory()->for($account)->create([
        'status' => InboxCommentStatus::Archived,
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/inbox/{$lead->id}?tab=open")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('filters.tab', 'open'));
});

it('redirects a non-lead comment deep link to its conversation lead', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    $lead = InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'dl-lead',
        'remote_created_at' => now()->subHour(),
    ]);
    $followUp = InboxComment::factory()->for($account)->inThread('dl-lead')->create([
        'remote_comment_id' => 'dl-follow',
        'remote_created_at' => now(),
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/inbox/{$followUp->id}")
        ->assertRedirect("/inbox/{$lead->id}");
});

it('redirects an owned-only thread deep link back to the inbox', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    $owned = InboxComment::factory()->for($account)->ownedByMe()->create([
        'remote_comment_id' => 'dl-owned',
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/inbox/{$owned->id}")
        ->assertRedirect('/inbox');
});

it('hides deep links to comments in inaccessible spaces', function () {
    $space = inboxSpace();
    $foreign = InboxComment::factory()
        ->for(Account::factory()->threads())
        ->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/inbox/{$foreign->id}")
        ->assertNotFound();
});

it('switches spaces via cookie redirect for accessible cross-space deep links', function () {
    $owner = User::factory()->create();
    $spaceA = Space::factory()->for($owner)->create();
    $spaceB = Space::factory()->for($owner)->create();
    $account = Account::factory()->for($spaceB)->threads()->create();
    $lead = InboxComment::factory()->for($account)->create();

    // withUnencryptedCookie: space_id is exempt from cookie encryption, so the
    // plain value must be sent for the middleware to read it (plain withCookie
    // arrives encrypted and unreadable in tests).
    $this->actingAs($owner)
        ->withUnencryptedCookie('space_id', (string) $spaceA->id)
        ->get("/inbox/{$lead->id}")
        ->assertRedirect("/inbox/{$lead->id}")
        ->assertPlainCookie('space_id', (string) $spaceB->id);

    $this->actingAs($owner)
        ->withUnencryptedCookie('space_id', (string) $spaceB->id)
        ->get("/inbox/{$lead->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('space.id', $spaceB->id)
            ->where('selected.id', $lead->id)
        );
});

it('rejects malformed or unknown deep link ids', function () {
    $space = inboxSpace();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox/999999')
        ->assertNotFound();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox/abc')
        ->assertNotFound();
});

it('falls back to the default tab and ignores the retired replied tab', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    InboxComment::factory()->for($account)->create(['status' => InboxCommentStatus::Open]);
    InboxComment::factory()->for($account)->create(['status' => InboxCommentStatus::Replied]);
    InboxComment::factory()->for($account)->create(['status' => InboxCommentStatus::Archived]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox?tab=replied')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.tab', 'unanswered')
            ->where('counts.unanswered', 1)
            ->where('counts.open', 2)
            ->where('counts.archived', 1)
            ->missing('counts.replied')
            ->loadDeferredProps(fn ($reload) => $reload->has('comments.data', 1))
        );
});

it('lists replied conversations alongside open ones in the all-open tab', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    InboxComment::factory()->for($account)->create(['status' => InboxCommentStatus::Open]);
    InboxComment::factory()->for($account)->create(['status' => InboxCommentStatus::Replied]);
    InboxComment::factory()->for($account)->create(['status' => InboxCommentStatus::Archived]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox?tab=open')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.tab', 'open')
            ->loadDeferredProps(fn ($reload) => $reload->has('comments.data', 2))
        );
});

it('lists only unanswered conversations in the needs-reply tab', function () {
    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    InboxComment::factory()->for($account)->create(['status' => InboxCommentStatus::Open]);
    InboxComment::factory()->for($account)->create(['status' => InboxCommentStatus::Replied]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/inbox?tab=unanswered')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.tab', 'unanswered')
            ->loadDeferredProps(fn ($reload) => $reload->has('comments.data', 1))
        );
});

/** A reply that failed to publish, ready to retry. */
function failedReply(Account $account, InboxComment $inbox, array $overrides = []): CommentReply
{
    return CommentReply::factory()->create(array_merge([
        'inbox_comment_id' => $inbox->id,
        'account_id' => $account->id,
        'reply_to_remote_id' => $inbox->remote_comment_id,
        'status' => CommentReplyStatus::Error,
        'metadata' => ['error' => 'boom', 'failed_at' => now()->toIso8601String()],
    ], $overrides));
}

it('re-dispatches the publish job and clears the error for a failed reply', function () {
    Bus::fake();

    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();
    $inbox = InboxComment::factory()->for($account)->create();
    $reply = failedReply($account, $inbox);

    $this->actingAs($space->user)
        ->postJson("/spaces/{$space->id}/inbox/replies/{$reply->id}/retry")
        ->assertSuccessful();

    $fresh = $reply->fresh();
    expect($fresh->status)->toBe(CommentReplyStatus::Draft)
        ->and($fresh->metadata)->not->toHaveKey('error')
        ->and($fresh->metadata)->not->toHaveKey('failed_at');

    Bus::assertDispatched(PublishCommentReply::class, fn ($job) => $job->notifyOnFailure === false);
});

it('re-threads a retry to the newest surviving inbound turn, skipping removed ones', function () {
    Bus::fake();

    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();

    $root = InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'root-9',
        'remote_created_at' => '2026-06-27T09:00:00+0000',
    ]);
    InboxComment::factory()->for($account)->inThread('root-9', 'root-9')->create([
        'remote_comment_id' => 'fan-fresh',
        'remote_created_at' => '2026-06-27T09:10:00+0000',
    ]);
    InboxComment::factory()->for($account)->inThread('root-9', 'root-9')->create([
        'remote_comment_id' => 'fan-removed',
        'remote_created_at' => '2026-06-27T09:20:00+0000',
        'removed_at' => now(),
    ]);

    $reply = failedReply($account, $root, ['reply_to_remote_id' => 'root-9']);

    $this->actingAs($space->user)
        ->postJson("/spaces/{$space->id}/inbox/replies/{$reply->id}/retry")
        ->assertSuccessful();

    expect($reply->fresh()->reply_to_remote_id)->toBe('fan-fresh');
});

it('422s and does not dispatch when the reply is not in an error state', function (CommentReplyStatus $state) {
    Bus::fake();

    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();
    $inbox = InboxComment::factory()->for($account)->create();
    $reply = failedReply($account, $inbox, ['status' => $state, 'metadata' => null]);

    $this->actingAs($space->user)
        ->postJson("/spaces/{$space->id}/inbox/replies/{$reply->id}/retry")
        ->assertStatus(422);

    expect($reply->fresh()->status)->toBe($state);
    Bus::assertNotDispatched(PublishCommentReply::class);
})->with([
    'published' => [CommentReplyStatus::Published],
    'draft' => [CommentReplyStatus::Draft],
    'processing' => [CommentReplyStatus::Processing],
]);

it('404s when retrying a reply whose account is not in the space', function () {
    Bus::fake();

    $spaceA = Space::factory()->create();
    $account = Account::factory()->for($spaceA)->threads()->create();
    $inbox = InboxComment::factory()->for($account)->create();
    $reply = failedReply($account, $inbox);

    $spaceB = inboxSpace();

    $this->actingAs($spaceB->user)
        ->postJson("/spaces/{$spaceB->id}/inbox/replies/{$reply->id}/retry")
        ->assertNotFound();

    Bus::assertNotDispatched(PublishCommentReply::class);
});

it('403s for a member who cannot edit posts when retrying', function () {
    Bus::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->threads()->create();
    $inbox = InboxComment::factory()->for($account)->create();
    $reply = failedReply($account, $inbox);

    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);

    $this->actingAs($member)
        ->postJson("/spaces/{$space->id}/inbox/replies/{$reply->id}/retry")
        ->assertForbidden();

    Bus::assertNotDispatched(PublishCommentReply::class);
});

it('422s when retrying against a removed comment', function () {
    Bus::fake();

    $space = inboxSpace();
    $account = Account::factory()->for($space)->threads()->create();
    $inbox = InboxComment::factory()->for($account)->create(['removed_at' => now()]);
    $reply = failedReply($account, $inbox);

    $this->actingAs($space->user)
        ->postJson("/spaces/{$space->id}/inbox/replies/{$reply->id}/retry")
        ->assertStatus(422);

    Bus::assertNotDispatched(PublishCommentReply::class);
});

it('422s when retrying on a platform that does not support replies', function () {
    Bus::fake();

    $space = inboxSpace();
    $account = Account::factory()->for($space)->tiktok()->create();
    $inbox = InboxComment::factory()->for($account)->create();
    $reply = failedReply($account, $inbox);

    $this->actingAs($space->user)
        ->postJson("/spaces/{$space->id}/inbox/replies/{$reply->id}/retry")
        ->assertStatus(422);

    Bus::assertNotDispatched(PublishCommentReply::class);
});
