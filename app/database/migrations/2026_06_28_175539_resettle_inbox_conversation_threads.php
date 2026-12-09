<?php

use App\Enums\InboxCommentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One-off repair for conversations grouped by the first thread migration: that
 * pass set thread roots but never re-derived each conversation's status, and any
 * reply that self-rooted before its parent was ingested stayed split off. Walk
 * every account's comments oldest-first to re-resolve roots, then settle each
 * conversation's lead (status, activity time, post link).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('inbox_comments')
            ->select('account_id')
            ->distinct()
            ->pluck('account_id')
            ->each(fn ($accountId) => $this->resettleAccount($accountId));
    }

    public function down(): void
    {
        // Data repair only; nothing to reverse.
    }

    private function resettleAccount(int $accountId): void
    {
        $rows = DB::table('inbox_comments')
            ->where('account_id', $accountId)
            ->orderBy('remote_created_at')
            ->orderBy('id')
            ->get(['id', 'remote_comment_id', 'remote_parent_id', 'remote_post_id', 'remote_created_at', 'is_owned_by_me', 'post_id', 'status']);

        $rootByRemote = [];

        foreach ($rows as $row) {
            $parent = $row->remote_parent_id;

            if ($parent === null || $parent === '' || ($row->remote_post_id !== null && $parent === $row->remote_post_id)) {
                $root = $row->remote_comment_id;
            } else {
                $root = $rootByRemote[$parent] ?? $row->remote_comment_id;
            }

            $rootByRemote[$row->remote_comment_id] = $root;
            $row->thread_root = $root;
        }

        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                DB::table('inbox_comments')
                    ->where('id', $row->id)
                    ->update(['thread_root_remote_id' => $row->thread_root]);
            }

            $rows->groupBy('thread_root')->each(fn ($thread) => $this->settleThread($thread));
        });
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $thread
     */
    private function settleThread($thread): void
    {
        $lead = $thread->where('is_owned_by_me', false)->first();

        if ($lead === null) {
            return;
        }

        $lastInbound = $thread->where('is_owned_by_me', false)->max('remote_created_at');
        $lastOwned = $thread->where('is_owned_by_me', true)->max('remote_created_at');
        $weSpokeLast = $lastOwned !== null && ($lastInbound === null || $lastOwned >= $lastInbound);

        $update = [
            'latest_activity_at' => $thread->max('remote_created_at'),
        ];

        if ($lead->post_id === null) {
            $update['post_id'] = $thread->pluck('post_id')->filter()->first();
        }

        // Leave a deliberate archive in place; only re-derive the unread/answered axis.
        if ((int) $lead->status !== InboxCommentStatus::Archived->value) {
            $update['status'] = $weSpokeLast
                ? InboxCommentStatus::Replied->value
                : InboxCommentStatus::Open->value;
        }

        DB::table('inbox_comments')->where('id', $lead->id)->update($update);
    }
};
