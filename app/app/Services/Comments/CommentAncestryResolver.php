<?php

namespace App\Services\Comments;

use App\Exceptions\OAuthRefreshException;
use App\Models\InboxComment;
use App\Services\OAuth\OAuthManager;

class CommentAncestryResolver
{
    /** Ancestor ceiling per walk; real reply chains are far shallower. */
    private const MAX_DEPTH = 10;

    public function __construct(
        private CommentManager $comments,
        private InboxCommentWriter $writer,
        private OAuthManager $oauth,
    ) {}

    /**
     * Backfill the missing ancestors of a self-rooted comment by walking up the
     * replied_to chain via the platform API, then let the writer stitch the
     * conversation back together. Heals turns whose webhooks were missed on
     * posts reconciliation never polls (anything not published through us —
     * our own replies are always readable with our token, which is exactly the
     * turn that goes missing). Stops at the first known comment, the root post,
     * or anything unreadable.
     *
     * @return bool Whether any missing turn was backfilled.
     */
    public function resolve(InboxComment $comment): bool
    {
        $account = $comment->account;

        if (! $this->oauth->isEnabled($account->social)) {
            return false;
        }

        try {
            $this->oauth->ensureFreshToken($account);
        } catch (OAuthRefreshException $e) {
            if (! $e->requiresReconnect) {
                report($e);
            }

            return false;
        }

        $driver = $this->comments->driver($account->social);

        $chain = [];
        $parentId = $comment->remote_parent_id;

        while ($parentId !== null && count($chain) < self::MAX_DEPTH) {
            if ($parentId === $comment->remote_post_id) {
                break;
            }

            $known = InboxComment::query()
                ->where('account_id', $account->id)
                ->where('remote_comment_id', $parentId)
                ->exists();

            if ($known) {
                break;
            }

            $row = $driver->fetchComment($account, $parentId);

            // Unreadable, or a root post rather than a reply — nothing above to walk.
            if ($row === null || $row['remote_parent_id'] === null) {
                break;
            }

            $chain[] = $row;
            $parentId = (string) $row['remote_parent_id'];
        }

        if ($chain === []) {
            return false;
        }

        // Store topmost-first so every parent exists before its child; each
        // store() resolves the row's root and regroups dangling descendants,
        // which pulls the original fragment back into its conversation.
        foreach (array_reverse($chain) as $row) {
            $this->writer->store($account, null, $row);
        }

        return true;
    }
}
