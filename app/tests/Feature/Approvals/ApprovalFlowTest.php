<?php

use App\Enums\Plan;
use App\Enums\PostStatus;
use App\Enums\SpacePermission;
use App\Jobs\PublishPost;
use App\Mail\Approvals\ApprovalRequested;
use App\Mail\Approvals\ChangesRequested;
use App\Mail\Approvals\NewReviewComment;
use App\Mail\Approvals\PostApproved;
use App\Models\Account;
use App\Models\Post;
use App\Models\PostReview;
use App\Models\ReviewComment;
use App\Models\ReviewRound;
use App\Models\Space;
use App\Models\User;
use App\Services\PostQuota;
use App\Services\Posts\PostReviewService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * @param  array<int, string>  $permissions
 */
function approvalMember(Space $space, array $permissions): User
{
    $user = User::factory()->create();
    $space->members()->attach($user->id, ['permissions' => $permissions, 'joined_at' => now()]);

    return $user;
}

function draftPost(Account $account, User $author, array $attrs = []): Post
{
    return Post::factory()->draft()->for($author)->for($account)->create($attrs);
}

function makePending(Space $space, Post $post, User $requester, bool $publishNow = true, ?Carbon $scheduledAt = null): PostReview
{
    return app(PostReviewService::class)->submit($space, $post, $requester, $publishNow, $scheduledAt);
}

// --- Submit ---

it('submits a draft post for approval and emails approvers', function () {
    Mail::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor);

    $this->actingAs($editor)
        ->post("/spaces/{$space->id}/reviews/submit", ['post_id' => $post->id])
        ->assertRedirect();

    expect($post->fresh()->status)->toBe(PostStatus::PendingApproval);

    $review = PostReview::where('post_id', $post->id)->first();
    expect($review)->not->toBeNull();
    expect($review->publish_now)->toBeTrue();

    // owner + the approve_posts member
    Mail::assertQueued(ApprovalRequested::class, 2);
});

it('routes a non-publisher composing a scheduled post into approval on save', function () {
    Mail::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);

    $payload = [
        'is_draft' => false,
        'space_id' => $space->id,
        'at' => now()->addDay()->getTimestampMs(),
        'items' => [['account_id' => $account->id, 'social' => $account->social, 'main' => ['content' => 'please review']]],
    ];

    $this->actingAs($editor)->post("/spaces/{$space->id}/posts", $payload)->assertRedirect();

    $review = PostReview::where('space_id', $space->id)->first();
    expect($review)->not->toBeNull();
    expect($review->publish_now)->toBeFalse();
    expect(Post::whereKey($review->post_id)->where('status', PostStatus::PendingApproval)->count())->toBe(1);
    Mail::assertQueued(ApprovalRequested::class);
});

it('creates a review per post when a non-publisher composes for several accounts', function () {
    Mail::fake();

    $space = Space::factory()->create();
    $accountA = Account::factory()->for($space)->create();
    $accountB = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);

    $payload = [
        'is_draft' => false,
        'space_id' => $space->id,
        'at' => now()->addDay()->getTimestampMs(),
        'items' => [
            ['account_id' => $accountA->id, 'social' => $accountA->social, 'main' => ['content' => 'same copy']],
            ['account_id' => $accountB->id, 'social' => $accountB->social, 'main' => ['content' => 'same copy']],
        ],
    ];

    $this->actingAs($editor)->post("/spaces/{$space->id}/posts", $payload)->assertRedirect();

    expect(PostReview::where('space_id', $space->id)->count())->toBe(2);
    expect(Post::where('status', PostStatus::PendingApproval)->count())->toBe(2);
    Mail::assertQueued(ApprovalRequested::class, 1);
    Mail::assertQueued(ApprovalRequested::class, fn (ApprovalRequested $mail) => $mail->postCount === 2);
});

it('keeps a draft a draft when a non-publisher saves as draft', function () {
    Mail::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);

    $payload = [
        'is_draft' => true,
        'space_id' => $space->id,
        'items' => [['account_id' => $account->id, 'social' => $account->social, 'main' => ['content' => 'just a draft']]],
    ];

    $this->actingAs($editor)->post("/spaces/{$space->id}/posts", $payload)->assertRedirect();

    expect(PostReview::count())->toBe(0);
    expect(Post::where('account_id', $account->id)->where('status', PostStatus::Draft)->count())->toBe(1);
    Mail::assertNotQueued(ApprovalRequested::class);
});

it('forbids a publisher from submitting for approval', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $publisher = approvalMember($space, ['create_posts', 'edit_posts', 'publish_posts']);
    $post = draftPost($account, $publisher);

    $this->actingAs($publisher)
        ->post("/spaces/{$space->id}/reviews/submit", ['post_id' => $post->id])
        ->assertStatus(422);
});

// --- Cron safety ---

it('does not let the scheduler publish a pending-approval post', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    Post::factory()->for($space->user)->for($account)->create([
        'status' => PostStatus::PendingApproval,
        'scheduled_at' => now()->subMinute(),
    ]);

    $this->artisan('posts:schedule')->assertExitCode(0);

    Queue::assertNotPushed(PublishPost::class);
});

// --- Permission gates ---

it('lets an editor submit but forbids them from approving', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $post = draftPost($account, $editor);
    makePending($space, $post, $editor);

    $this->actingAs($editor)
        ->post("/spaces/{$space->id}/reviews/{$post->id}/approve")
        ->assertForbidden();
});

// --- Approve ---

it('approves a scheduled post, recording the decider and emailing the author', function () {
    Mail::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $approver = approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor);
    makePending($space, $post, $editor, publishNow: false, scheduledAt: now()->addDay());

    $this->actingAs($approver)
        ->post("/spaces/{$space->id}/reviews/{$post->id}/approve")
        ->assertRedirect();

    expect($post->fresh()->status)->toBe(PostStatus::Scheduled);

    $review = PostReview::where('post_id', $post->id)->first();
    expect($review->decision)->toBe(PostReview::DECISION_APPROVED);
    expect($review->decided_by_user_id)->toBe($approver->id);

    Mail::assertQueued(PostApproved::class);
});

it('dispatches the publish job immediately when approving a publish-now post', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $approver = approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor);
    makePending($space, $post, $editor, publishNow: true);

    $this->actingAs($approver)
        ->post("/spaces/{$space->id}/reviews/{$post->id}/approve")
        ->assertRedirect();

    expect($post->fresh()->status)->toBe(PostStatus::Scheduled);
    Queue::assertPushed(PublishPost::class, fn ($job) => $job->post->id === $post->id);
});

it('charges the owner when a post is submitted for review, not when it is approved', function () {
    Mail::fake();
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $approver = approvalMember($space, ['approve_posts']);

    // Limit-minus-one posts are already spent, leaving this draft the last one.
    Post::factory()->count(Plan::Free->monthlyPostLimit() - 1)->for($space->user)->for($account)->create();

    $first = draftPost($account, $editor);
    $second = draftPost($account, $editor);

    // Submitting is a request to publish, so the last post is spent here.
    makePending($space, $first, $editor, publishNow: false, scheduledAt: now()->addDay());
    expect(app(PostQuota::class)->postsUsedThisMonth($space->user))->toBe(Plan::Free->monthlyPostLimit());

    // The pool is gone, so the second draft cannot enter the queue at all.
    expect(fn () => makePending($space, $second, $editor, publishNow: false, scheduledAt: now()->addDay()))
        ->toThrow(HttpException::class);
    expect($second->fresh()->status)->toBe(PostStatus::Draft);

    // Approving is free — the post was paid for on the way in, so a reviewer
    // never hits the cap on a post already waiting for them.
    $this->actingAs($approver)
        ->post("/spaces/{$space->id}/reviews/{$first->id}/approve")
        ->assertRedirect();

    expect($first->fresh()->status)->toBe(PostStatus::Scheduled);
    expect(app(PostQuota::class)->postsUsedThisMonth($space->user))->toBe(Plan::Free->monthlyPostLimit());
});

it('keeps every account of a fan-out approvable once it clears review', function () {
    Mail::fake();
    Queue::fake();

    $space = Space::factory()->create();
    $accounts = Account::factory()->count(3)->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $approver = approvalMember($space, ['approve_posts']);

    // Filling to limit-minus-three leaves exactly what this fan-out needs.
    Post::factory()->count(Plan::Free->monthlyPostLimit() - $accounts->count())->for($space->user)->for($accounts->first())->create();

    $cluster = (string) Str::ulid();
    $posts = $accounts->map(fn (Account $target) => draftPost($target, $editor, ['cluster_id' => $cluster]));

    foreach ($posts as $post) {
        makePending($space, $post, $editor, publishNow: false, scheduledAt: now()->addDay());
    }

    // All three are reserved while they wait, so nothing can eat the pool
    // between review and approval.
    expect(app(PostQuota::class)->postsUsedThisMonth($space->user))->toBe(Plan::Free->monthlyPostLimit());

    foreach ($posts as $post) {
        $this->actingAs($approver)
            ->post("/spaces/{$space->id}/reviews/{$post->id}/approve")
            ->assertRedirect();
    }

    // Every account went live — the quota can no longer publish some and refuse
    // the rest partway through a fan-out.
    expect($posts->map(fn (Post $post) => $post->fresh()->status)->all())
        ->each->toBe(PostStatus::Scheduled);
    expect(app(PostQuota::class)->postsUsedThisMonth($space->user))->toBe(Plan::Free->monthlyPostLimit());
});

// --- Request changes ---

it('sends a post back to draft with feedback and emails the author', function () {
    Mail::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $approver = approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor);
    makePending($space, $post, $editor);

    $this->actingAs($approver)
        ->post("/spaces/{$space->id}/reviews/{$post->id}/request-changes", ['comment' => 'Tighten the CTA'])
        ->assertRedirect();

    expect($post->fresh()->status)->toBe(PostStatus::Draft);

    $review = PostReview::where('post_id', $post->id)->first();
    expect($review->decision)->toBe(PostReview::DECISION_CHANGES_REQUESTED);

    expect(ReviewComment::where('post_review_id', $review->id)->where('body', 'Tighten the CTA')->exists())->toBeTrue();
    Mail::assertQueued(ChangesRequested::class);
});

it('reuses the same review row when a post is resubmitted', function () {
    Mail::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $approver = approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor);

    $first = makePending($space, $post, $editor);

    app(PostReviewService::class)->requestChanges($first->fresh(), $approver, null);

    $this->actingAs($editor)
        ->post("/spaces/{$space->id}/reviews/submit", ['post_id' => $post->id])
        ->assertRedirect();

    expect(PostReview::where('post_id', $post->id)->count())->toBe(1);
    $review = PostReview::where('post_id', $post->id)->first();
    expect($review->id)->toBe($first->id);
    expect($review->decision)->toBeNull();

    // The superseded "changes requested" decision is preserved as history.
    $rounds = ReviewRound::where('post_review_id', $first->id)->get();
    expect($rounds)->toHaveCount(1);
    expect($rounds->first()->decision)->toBe(PostReview::DECISION_CHANGES_REQUESTED);
    expect($rounds->first()->decided_by_user_id)->toBe($approver->id);
    expect($rounds->first()->requested_by_user_id)->toBe($editor->id);
});

it('preserves every decision as immutable history across multiple review rounds', function () {
    Mail::fake();
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $approver = approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor);

    $service = app(PostReviewService::class);
    $scheduledAt = now()->addDay();

    // Round 1: submitted, changes requested.
    $review = makePending($space, $post, $editor, publishNow: false, scheduledAt: $scheduledAt);
    $service->requestChanges($review->fresh(), $approver, 'first pass');

    // Round 2: resubmitted, changes requested again.
    makePending($space, $post, $editor, publishNow: false, scheduledAt: $scheduledAt);
    $service->requestChanges($review->fresh(), $approver, 'second pass');

    // Round 3: resubmitted, approved.
    makePending($space, $post, $editor, publishNow: false, scheduledAt: $scheduledAt);
    $service->approve($review->fresh(), $approver);

    // Still one review row per post...
    expect(PostReview::where('post_id', $post->id)->count())->toBe(1);

    // ...with both superseded decisions kept as ordered, immutable rounds.
    $rounds = ReviewRound::where('post_review_id', $review->id)->oldest()->get();
    expect($rounds)->toHaveCount(2);
    expect($rounds->pluck('decision')->all())->toBe([
        PostReview::DECISION_CHANGES_REQUESTED,
        PostReview::DECISION_CHANGES_REQUESTED,
    ]);
    expect($rounds->every(fn ($round) => $round->decided_by_user_id === $approver->id))->toBeTrue();

    // The current row holds the final decision.
    expect($review->fresh()->decision)->toBe(PostReview::DECISION_APPROVED);
});

// --- Cascade cleanup on post deletion ---

it('discards the review thread when the reviewed post is deleted', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $post = draftPost($account, $editor);
    $review = makePending($space, $post, $editor);

    $review->comments()->create([
        'user_id' => $editor->id,
        'body' => 'note',
    ]);

    $post->delete();

    expect(PostReview::where('post_id', $post->id)->exists())->toBeFalse();
    expect(ReviewComment::where('post_review_id', $review->id)->exists())->toBeFalse();
});

it('keeps a post review when a sibling post is deleted', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);

    $clusterId = (string) Str::ulid();
    $reviewed = Post::factory()->draft()->for($editor)->for($account)->create(['cluster_id' => $clusterId]);
    $sibling = Post::factory()->draft()->for($editor)->for($account)->create(['cluster_id' => $clusterId]);

    makePending($space, $reviewed, $editor);

    $sibling->delete();
    expect(PostReview::where('post_id', $reviewed->id)->exists())->toBeTrue();

    $reviewed->delete();
    expect(PostReview::where('post_id', $reviewed->id)->exists())->toBeFalse();
});

// --- Concurrency ---

it('rejects approving a post that is no longer pending', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $approver = approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor);
    makePending($space, $post, $editor);

    $this->actingAs($approver)->post("/spaces/{$space->id}/reviews/{$post->id}/approve")->assertRedirect();

    $this->actingAs($approver)
        ->post("/spaces/{$space->id}/reviews/{$post->id}/approve")
        ->assertStatus(409);
});

// --- Shared comments ---

it('stores one shared comment from a reviewer-only member', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $reviewer = approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor);
    $review = makePending($space, $post, $editor);

    $this->actingAs($reviewer)
        ->post("/spaces/{$space->id}/reviews/{$post->id}/comments", ['body' => 'looks good'])
        ->assertRedirect();

    $comment = ReviewComment::where('post_review_id', $review->id)->where('body', 'looks good')->first();
    expect($comment->user_id)->toBe($reviewer->id);
    expect($comment->getAttributes())->not->toHaveKey('visibility');
});

it('renders a first-class approval queue and opens a review by its permanent url', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['display_name' => 'Atlas Coffee']);
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $reviewer = approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor, ['content' => 'Review this launch post']);
    $review = makePending($space, $post, $editor, publishNow: false, scheduledAt: now()->addDay());

    $this->actingAs($reviewer)
        ->withCookie('space_id', (string) $space->id)
        ->get('/approvals')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('approvals')
            ->where('counts.waiting', 1)
            ->where('filters.tab', 'waiting')
            ->has('reviews.data', 1)
            ->where('reviews.data.0.post.content', 'Review this launch post')
            ->where('selected', null)
        );

    $this->actingAs($reviewer)
        ->withCookie('space_id', (string) $space->id)
        ->get(route('approvals.show', $review))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('approvals')
            ->where('selected.id', $review->id)
            ->where('selected.post.id', $post->id)
            ->where('selected.post.account.id', $account->id)
            ->where('selected.post.children', [])
            ->where('selected.comments', [])
            ->where('selected.rounds', [])
            ->where('selected.scheduled_at', $review->scheduled_at->toISOString())
        );

    expect((new ApprovalRequested($review, $reviewer))->content()->with['url'])
        ->toBe(route('approvals.show', $review));
});

it('keeps old post review links working after the post leaves the pending queue', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $approver = approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor);
    $review = makePending($space, $post, $editor);

    app(PostReviewService::class)->requestChanges($review, $approver, 'Please revise this');

    $this->actingAs($editor)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?review='.$post->id)
        ->assertRedirect(route('approvals.show', $review));

    $this->actingAs($editor)
        ->withCookie('space_id', (string) $space->id)
        ->get(route('approvals.show', $review))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.tab', 'changes_requested')
            ->where('selected.decision', PostReview::DECISION_CHANGES_REQUESTED)
        );
});

it('requires actionable feedback when a reviewer sends a post back', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $reviewer = approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor);
    makePending($space, $post, $editor);

    $this->actingAs($reviewer)
        ->post("/spaces/{$space->id}/reviews/{$post->id}/request-changes", ['comment' => ''])
        ->assertSessionHasErrors('comment');

    expect($post->fresh()->status)->toBe(PostStatus::PendingApproval);
});

it('stores requested-change feedback without a visibility mode', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $post = draftPost($account, $editor);
    $review = makePending($space, $post, $editor);

    $this->actingAs($space->user)
        ->post("/spaces/{$space->id}/reviews/{$post->id}/request-changes", [
            'comment' => 'Please revise this for the client',
        ])
        ->assertRedirect();

    $comment = $review->comments()->first();

    expect($comment->body)->toBe('Please revise this for the client');
    expect($comment->getAttributes())->not->toHaveKey('visibility');
});

it('shows every comment to content editors and reviewer-only members', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $reviewer = approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor);
    $review = makePending($space, $post, $editor);

    ReviewComment::factory()->for($review, 'review')->create(['body' => 'first note']);
    ReviewComment::factory()->for($review, 'review')->create(['body' => 'second note']);

    $this->actingAs($editor)
        ->withCookie('space_id', (string) $space->id)
        ->get(route('approvals.show', $review))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('approvals')
            ->has('selected.comments', 2)
        );

    $this->actingAs($reviewer)
        ->withCookie('space_id', (string) $space->id)
        ->get(route('approvals.show', $review))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('approvals')
            ->has('selected.comments', 2)
            ->where('selected.comments.0.body', 'first note')
            ->where('selected.comments.1.body', 'second note')
        );
});

it('emails every participant about a new shared comment', function () {
    Mail::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $reviewer = approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor);
    makePending($space, $post, $editor);

    // The reviewer comments first, becoming a thread participant.
    $this->actingAs($reviewer)
        ->post("/spaces/{$space->id}/reviews/{$post->id}/comments", ['body' => 'a question'])
        ->assertRedirect();

    Mail::fake();

    // A staff member's reply is shared with that reviewer.
    $this->actingAs($editor)
        ->post("/spaces/{$space->id}/reviews/{$post->id}/comments", ['body' => 'the answer'])
        ->assertRedirect();

    Mail::assertQueued(NewReviewComment::class, 1);
    Mail::assertQueued(NewReviewComment::class, fn (NewReviewComment $mail) => $mail->hasTo($reviewer->email));
});

it('notifies the author when a staff comment is added, excluding the author', function () {
    Mail::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $approver = approvalMember($space, ['approve_posts']);
    $post = draftPost($account, $editor);
    makePending($space, $post, $editor);

    $this->actingAs($approver)
        ->post("/spaces/{$space->id}/reviews/{$post->id}/comments", ['body' => 'one note'])
        ->assertRedirect();

    Mail::assertQueued(NewReviewComment::class, 1);
    Mail::assertQueued(NewReviewComment::class, fn (NewReviewComment $mail) => $mail->hasTo($editor->email));
});

// --- Permission round-trip + edit lock ---

it('grants approve access through an invitation permission', function () {
    $space = Space::factory()->create();
    $approver = approvalMember($space, ['approve_posts']);

    expect($space->fresh()->hasPermission($approver, SpacePermission::ApprovePosts))->toBeTrue();
});

it('blocks editing a post while it is pending approval', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $post = draftPost($account, $editor);
    makePending($space, $post, $editor);

    $this->actingAs($editor)
        ->putJson("/spaces/{$space->id}/posts/{$post->id}", ['content' => 'edited while pending'])
        ->assertForbidden();
});

it('lets the author withdraw a post back to draft', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $post = draftPost($account, $editor);
    makePending($space, $post, $editor);

    $this->actingAs($editor)
        ->post("/spaces/{$space->id}/reviews/{$post->id}/withdraw")
        ->assertRedirect();

    expect($post->fresh()->status)->toBe(PostStatus::Draft);
    expect(PostReview::where('post_id', $post->id)->exists())->toBeFalse();
});

it('discards the review thread on withdraw and lets the author re-submit fresh', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $post = draftPost($account, $editor);
    $review = makePending($space, $post, $editor);

    $review->comments()->create([
        'user_id' => $editor->id,
        'body' => 'note before withdrawing',
    ]);

    $this->actingAs($editor)
        ->post("/spaces/{$space->id}/reviews/{$post->id}/withdraw")
        ->assertRedirect();

    expect(ReviewComment::where('post_review_id', $review->id)->exists())->toBeFalse();

    $this->actingAs($editor)
        ->post("/spaces/{$space->id}/reviews/submit", ['post_id' => $post->id])
        ->assertRedirect();

    $fresh = PostReview::where('post_id', $post->id)->first();
    expect($fresh)->not->toBeNull();
    expect($fresh->id)->not->toBe($review->id);
    expect($fresh->isPending())->toBeTrue();
    expect($fresh->comments()->count())->toBe(0);
});

// --- Quota at approval ---

it('blocks submitting for approval when the workspace owner is at the monthly post limit', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    // Fill the Free plan's monthly pool with scheduled posts created this month.
    for ($i = 0; $i < Plan::Free->monthlyPostLimit(); $i++) {
        Post::factory()->for($space->user)->for($account)->create([
            'cluster_id' => (string) Str::ulid(),
            'status' => PostStatus::Scheduled,
            'scheduled_at' => now()->addDay(),
        ]);
    }

    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $post = draftPost($account, $editor);

    // Review is the charging moment, so a full pool refuses here rather than
    // letting the post wait in a queue it could never leave.
    expect(fn () => makePending($space, $post, $editor, publishNow: false, scheduledAt: now()->addDay()))
        ->toThrow(HttpException::class);

    expect($post->fresh()->status)->toBe(PostStatus::Draft);
    expect(PostReview::where('post_id', $post->id)->exists())->toBeFalse();
});

// --- Legacy comment payloads ---

it('ignores a legacy visibility value and stores a shared comment', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $editor = approvalMember($space, ['create_posts', 'edit_posts']);
    $post = draftPost($account, $editor);
    $review = makePending($space, $post, $editor);

    $this->actingAs($editor)
        ->postJson("/spaces/{$space->id}/reviews/{$post->id}/comments", ['body' => 'note', 'visibility' => 'internal'])
        ->assertRedirect();

    $comment = ReviewComment::where('post_review_id', $review->id)->where('body', 'note')->first();
    expect($comment->getAttributes())->not->toHaveKey('visibility');
});
