<?php

namespace App\Http\Controllers;

use App\Enums\CommentReplyStatus;
use App\Enums\InboxCommentStatus;
use App\Http\Requests\Inbox\StoreInboxReplyRequest;
use App\Http\Resources\AccountResource;
use App\Http\Resources\CommentReplyResource;
use App\Http\Resources\InboxCommentResource;
use App\Jobs\PublishCommentReply;
use App\Models\CommentReply;
use App\Models\InboxComment;
use App\Models\Space;
use App\Services\Comments\CommentManager;
use App\Services\Publishing\PublishManager;
use App\Traits\RespondsToInertia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class InboxController extends Controller
{
    use RespondsToInertia;

    /**
     * Tab slug -> stored statuses. Replied conversations stay in the open
     * list (the status badge tells them apart); owned-by-me rows are never
     * listed. Order is load-bearing: a bare deep link resolves to the first
     * tab that lists it, so 'unanswered' must precede 'open'.
     */
    private const TABS = [
        'unanswered' => [InboxCommentStatus::Open],
        'open' => [InboxCommentStatus::Open, InboxCommentStatus::Replied],
        'archived' => [InboxCommentStatus::Archived],
    ];

    public function index(Request $request, CommentManager $comments, ?InboxComment $inboxComment = null): InertiaResponse|RedirectResponse
    {
        $space = $request->attributes->get('space');
        Gate::authorize('editPosts', $space);

        if ($inboxComment !== null) {
            $resolved = $this->resolveDeepLink($request, $space, $inboxComment);

            if ($resolved instanceof RedirectResponse) {
                return $resolved;
            }

            $inboxComment = $resolved;
        }

        $accountIds = $space->accounts()->pluck('id');

        $tab = $request->query('tab');
        if (! is_string($tab) || ! array_key_exists($tab, self::TABS)) {
            // A bare deep link lands on the tab that actually lists the
            // conversation, so the selected row is visible next to the thread.
            $tab = ($inboxComment
                ? collect(self::TABS)->search(fn (array $statuses) => in_array($inboxComment->status, $statuses, true))
                : false) ?: 'unanswered';
        }
        $statuses = self::TABS[$tab];

        $selectedAccountIds = collect((array) $request->query('account_ids', []))
            ->reject(fn ($value) => $value === '' || $value === null)
            ->values();

        $filteredAccountIds = $selectedAccountIds->isNotEmpty()
            ? $accountIds->intersect($selectedAccountIds)->values()
            : $accountIds;

        $byStatus = InboxComment::query()
            ->whereIn('account_id', $filteredAccountIds)
            ->conversationLeads()
            ->groupBy('status')
            ->selectRaw('status, count(*) as aggregate')
            ->pluck('aggregate', 'status')
            ->mapWithKeys(fn ($aggregate, $status) => [(int) $status => (int) $aggregate]);

        $counts = collect(self::TABS)
            ->map(fn (array $statuses) => collect($statuses)->sum(fn (InboxCommentStatus $status) => $byStatus->get($status->value, 0)))
            ->all();

        return inertia('inbox', [
            'space' => $space->only('id', 'name', 'timezone'),
            'accounts' => AccountResource::collection($space->accounts),
            'supported' => $comments->supported(),
            'has_capable_account' => $space->accounts()->whereIn('social', $comments->supported())->exists(),
            'filters' => [
                'tab' => $tab,
                'account_ids' => $selectedAccountIds->map(fn ($id) => (string) $id)->all(),
            ],
            'counts' => $counts,
            'selected' => $inboxComment
                ? InboxCommentResource::make($inboxComment->load(['account', 'post.media', 'threadComments.replies.user']))->resolve()
                : null,
            'comments' => Inertia::defer(function () use ($filteredAccountIds, $statuses) {
                // One row per conversation: list only the lead comment, newest
                // activity first. Paginated (?page=N) rather than infinite-
                // scrolled so a position survives archiving mid-list.
                $comments = InboxComment::query()
                    ->whereIn('account_id', $filteredAccountIds)
                    ->conversationLeads()
                    ->whereIn('status', $statuses)
                    ->with(['account', 'threadComments.replies.user'])
                    ->orderByRaw('COALESCE(latest_activity_at, remote_created_at) DESC')
                    ->orderByDesc('id')
                    ->paginate(20)
                    // Keeps tab + account_ids on the paginator's own links.
                    ->withQueryString();

                $resource = InboxCommentResource::collection($comments);
                // Rows render a preview; the open conversation ships its turns
                // in `selected`. Sending both would send every page twice.
                $resource->collection->each->withoutThread();

                return $resource;
            }),
        ]);
    }

    /**
     * Resolve a deep-linked comment to its canonical, viewable form: switch to
     * its space when needed (via cookie + redirect, so every cookie-derived
     * surface stays consistent) and normalize the URL to the conversation lead.
     */
    private function resolveDeepLink(Request $request, Space $space, InboxComment $inboxComment): InboxComment|RedirectResponse
    {
        $commentSpace = $inboxComment->account->space;

        abort_unless(Gate::allows('view', $commentSpace), 404);

        if ($commentSpace->id !== $space->id) {
            // Queued so it outlives ResolveCurrentSpace's fallback cookie,
            // which is written later in the response phase and would win over
            // a cookie attached directly to this redirect.
            Cookie::queue(cookie('space_id', (string) $commentSpace->id, 525600, '/', null, false, false));

            return redirect()->route('inbox', ['inboxComment' => $inboxComment->id, ...$request->query()]);
        }

        $lead = $inboxComment->conversationLead();

        if ($lead === null) {
            return redirect()->route('inbox', $request->query());
        }

        if ($lead->isNot($inboxComment)) {
            return redirect()->route('inbox', ['inboxComment' => $lead->id, ...$request->query()]);
        }

        return $inboxComment;
    }

    /**
     * Queue a reply to an inbound comment. Reuses the publish reply axis.
     */
    public function reply(StoreInboxReplyRequest $request, Space $space, InboxComment $inboxComment, PublishManager $manager): CommentReplyResource|RedirectResponse
    {
        Gate::authorize('editPosts', $space);
        $this->assertCommentInSpace($space, $inboxComment);

        abort_if($inboxComment->removed_at !== null, 422, 'This comment was removed and can no longer be replied to.');

        if (! $manager->supportsReply($inboxComment->account->social)) {
            abort(422, "Replying isn't supported on {$inboxComment->account->social} yet.");
        }

        $reply = $inboxComment->replies()->create([
            'status' => \App\Enums\CommentReplyStatus::Draft,
            'account_id' => $inboxComment->account_id,
            'user_id' => $request->user()->id,
            'content' => $request->validated()['content'],
            // Reply to their most recent turn so it threads correctly on-platform.
            'reply_to_remote_id' => $this->latestInboundRemoteId($inboxComment),
        ]);

        PublishCommentReply::dispatch($reply);

        return $this->inertiaOr($request, fn () => redirect()->back(), fn () => new CommentReplyResource($reply));
    }

    /**
     * Re-attempt a failed reply. Resets it to Draft, clears the stale error, and
     * re-threads to the freshest surviving inbound turn, then re-dispatches the
     * publish job (idempotent on platform_id; runs only from Draft/Processing).
     * The status flip is an atomic, status-guarded UPDATE so two concurrent
     * retries can never queue two jobs.
     */
    public function retry(Request $request, Space $space, CommentReply $reply, PublishManager $manager): CommentReplyResource|RedirectResponse
    {
        Gate::authorize('editPosts', $space);
        $this->assertReplyInSpace($space, $reply);

        abort_unless($reply->status === CommentReplyStatus::Error, 422, "This reply isn't in a failed state.");

        $inbox = $reply->inboxComment;

        // Same object pre-checks reply() runs — a clean 422 instead of burning a
        // queue cycle the job would only markError anyway.
        abort_if($inbox === null, 422, 'The comment this reply targets no longer exists.');
        abort_if($inbox->removed_at !== null, 422, 'This comment was removed and can no longer be replied to.');

        if (! $manager->supportsReply($reply->account->social)) {
            abort(422, "Replying isn't supported on {$reply->account->social} yet.");
        }

        // Atomic Error -> Draft. Of N concurrent retries exactly one row-update
        // matches (affected = 1); the losers match 0 and abort — so at most one
        // publish job is ever queued per retry-storm.
        $flipped = CommentReply::query()
            ->whereKey($reply->getKey())
            ->where('status', CommentReplyStatus::Error)
            ->update(['status' => CommentReplyStatus::Draft]);

        abort_if($flipped === 0, 422, "This reply isn't in a failed state.");

        // Winner-only work: clear the stale error and re-thread to the freshest
        // inbound turn (the removed-target case is the commonest retryable
        // failure), mirroring reply(). A model save so the casts apply.
        $reply->update([
            'status' => CommentReplyStatus::Draft,
            'reply_to_remote_id' => $this->latestInboundRemoteId($inbox),
            'metadata' => Arr::except($reply->metadata ?? [], ['error', 'failed_at']),
        ]);

        // Dispatch last, so the job can't flip to Processing before these writes
        // land. notifyOnFailure: false — the user is watching, so a re-failure
        // surfaces inline; a second alert email to the drafter would be noise.
        PublishCommentReply::dispatch($reply, notifyOnFailure: false);

        return $this->inertiaOr($request, fn () => redirect()->back(), fn () => new CommentReplyResource($reply));
    }

    /**
     * Archive or reopen a comment (local state only).
     */
    public function update(Request $request, Space $space, InboxComment $inboxComment): Response|RedirectResponse
    {
        Gate::authorize('editPosts', $space);
        $this->assertCommentInSpace($space, $inboxComment);

        $validated = $request->validate([
            'status' => ['required', Rule::enum(InboxCommentStatus::class)],
        ]);

        $status = InboxCommentStatus::from((int) $validated['status']);

        abort_unless(in_array($status, [InboxCommentStatus::Open, InboxCommentStatus::Archived], true), 422);

        $inboxComment->update(['status' => $status]);

        return $this->inertiaOr($request, fn () => redirect()->back(), fn () => response()->noContent());
    }

    /**
     * Bulk archive/reopen selected comments, scoped to the space.
     */
    public function bulkUpdate(Request $request, Space $space): Response|RedirectResponse
    {
        Gate::authorize('editPosts', $space);

        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
            'status' => ['required', Rule::enum(InboxCommentStatus::class)],
        ]);

        $status = InboxCommentStatus::from((int) $validated['status']);

        abort_unless(in_array($status, [InboxCommentStatus::Open, InboxCommentStatus::Archived], true), 422);

        InboxComment::query()
            ->whereIn('id', $validated['ids'])
            ->whereHas('account', fn ($q) => $q->where('space_id', $space->id))
            ->update(['status' => $status]);

        return $this->inertiaOr($request, fn () => redirect()->back(), fn () => response()->noContent());
    }

    /**
     * The remote id of the newest still-present inbound turn in the conversation,
     * falling back to the selected comment when it stands alone.
     */
    private function latestInboundRemoteId(InboxComment $inboxComment): string
    {
        $latest = InboxComment::query()
            ->where('account_id', $inboxComment->account_id)
            ->where('thread_root_remote_id', $inboxComment->thread_root_remote_id)
            ->where('is_owned_by_me', false)
            ->whereNull('removed_at')
            ->orderByDesc('remote_created_at')
            ->orderByDesc('id')
            ->first();

        return ($latest ?? $inboxComment)->remote_comment_id;
    }

    private function assertCommentInSpace(Space $space, InboxComment $inboxComment): void
    {
        abort_unless($space->accounts()->whereKey($inboxComment->account_id)->exists(), 404);
    }

    private function assertReplyInSpace(Space $space, CommentReply $reply): void
    {
        abort_unless($space->accounts()->whereKey($reply->account_id)->exists(), 404);
    }
}
