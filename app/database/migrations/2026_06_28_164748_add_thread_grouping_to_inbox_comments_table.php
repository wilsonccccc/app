<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_comments', function (Blueprint $table) {
            // The conversation root: the remote id of the first comment in the
            // thread (the one replying directly to the post). Lets us collapse a
            // whole back-and-forth into a single inbox entry.
            $table->string('thread_root_remote_id')->nullable()->after('remote_parent_id');
            // Newest turn time across the thread, so reopened conversations sort
            // to the top instead of by their (old) root timestamp.
            $table->timestamp('latest_activity_at')->nullable()->after('remote_created_at');

            $table->index(['account_id', 'thread_root_remote_id']);
            $table->index(['account_id', 'status', 'latest_activity_at']);
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('inbox_comments', function (Blueprint $table) {
            $table->dropIndex(['account_id', 'thread_root_remote_id']);
            $table->dropIndex(['account_id', 'status', 'latest_activity_at']);
            $table->dropColumn(['thread_root_remote_id', 'latest_activity_at']);
        });
    }

    /**
     * Resolve a thread root for every existing row. Walking chronologically means
     * a parent is always assigned before its children, so each child can inherit
     * its parent's root from the in-memory map.
     */
    private function backfill(): void
    {
        DB::table('inbox_comments')
            ->select('account_id')
            ->distinct()
            ->pluck('account_id')
            ->each(function ($accountId) {
                $rows = DB::table('inbox_comments')
                    ->where('account_id', $accountId)
                    ->orderBy('remote_created_at')
                    ->orderBy('id')
                    ->get(['id', 'remote_comment_id', 'remote_parent_id', 'remote_post_id', 'remote_created_at', 'is_owned_by_me']);

                $rootByRemote = [];
                $latestByRoot = [];
                $leadIdByRoot = [];

                foreach ($rows as $row) {
                    $parent = $row->remote_parent_id;

                    if ($parent === null || $parent === '' || ($row->remote_post_id !== null && $parent === $row->remote_post_id)) {
                        $root = $row->remote_comment_id;
                    } else {
                        $root = $rootByRemote[$parent] ?? $row->remote_comment_id;
                    }

                    $rootByRemote[$row->remote_comment_id] = $root;

                    DB::table('inbox_comments')
                        ->where('id', $row->id)
                        ->update(['thread_root_remote_id' => $root]);

                    if ($row->remote_created_at !== null
                        && (! isset($latestByRoot[$root]) || $row->remote_created_at > $latestByRoot[$root])) {
                        $latestByRoot[$root] = $row->remote_created_at;
                    }

                    // Rows are walked oldest-first, so the first inbound comment we
                    // see in a thread is its lead.
                    if (! $row->is_owned_by_me && ! isset($leadIdByRoot[$root])) {
                        $leadIdByRoot[$root] = $row->id;
                    }
                }

                foreach ($leadIdByRoot as $root => $leadId) {
                    if (isset($latestByRoot[$root])) {
                        DB::table('inbox_comments')
                            ->where('id', $leadId)
                            ->update(['latest_activity_at' => $latestByRoot[$root]]);
                    }
                }
            });
    }
};
