<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * post_reviews originally keyed each review by cluster_id. Approvals are now
     * per-post, so a review points at a single root post. The create migration
     * had already shipped, so editing it never re-ran in production — this
     * converts the live table in place. Fresh installs reach the same end state
     * (create with cluster_id → convert here).
     */
    public function up(): void
    {
        if (Schema::hasColumn('post_reviews', 'post_id')) {
            return;
        }

        Schema::table('post_reviews', function (Blueprint $table) {
            $table->unsignedBigInteger('post_id')->nullable()->after('space_id');
        });

        // Map each cluster-level review onto the earliest root post in its cluster.
        DB::statement(
            'UPDATE post_reviews SET post_id = ('
            .'SELECT MIN(posts.id) FROM posts '
            .'WHERE posts.cluster_id = post_reviews.cluster_id AND posts.parent_id IS NULL'
            .')'
        );

        // Drop reviews whose cluster has no root post left to attach to.
        DB::table('post_reviews')->whereNull('post_id')->delete();

        Schema::table('post_reviews', function (Blueprint $table) {
            $table->unsignedBigInteger('post_id')->nullable(false)->change();
        });

        Schema::table('post_reviews', function (Blueprint $table) {
            $table->unique('post_id');
            $table->foreign('post_id')->references('id')->on('posts')->cascadeOnDelete();
        });

        Schema::table('post_reviews', function (Blueprint $table) {
            $table->dropUnique(['cluster_id']);
        });

        Schema::table('post_reviews', function (Blueprint $table) {
            $table->dropColumn('cluster_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('post_reviews', 'cluster_id')) {
            return;
        }

        Schema::table('post_reviews', function (Blueprint $table) {
            $table->string('cluster_id', 26)->nullable()->after('space_id');
        });

        DB::statement(
            'UPDATE post_reviews SET cluster_id = ('
            .'SELECT posts.cluster_id FROM posts WHERE posts.id = post_reviews.post_id'
            .')'
        );

        Schema::table('post_reviews', function (Blueprint $table) {
            $table->dropForeign(['post_id']);
            $table->dropUnique(['post_id']);
            $table->dropColumn('post_id');
        });

        Schema::table('post_reviews', function (Blueprint $table) {
            $table->unique('cluster_id');
        });
    }
};
