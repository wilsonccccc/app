<?php

use App\Models\Post;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Several drivers used to store an empty array when a platform answered
     * with no data for a post. Once written it is indistinguishable from a
     * measurement, and it passes every NOT NULL filter in the analytics layer,
     * so it entered averages and post counts as a real zero.
     *
     * The drivers no longer write it; this clears what they already wrote.
     * `analytics` is a `json` column, which PostgreSQL gives no equality
     * operator, so the comparison casts to text — which also keeps the
     * migration runnable on the SQLite test database.
     */
    public function up(): void
    {
        Post::query()
            ->whereNotNull('analytics')
            ->whereRaw("CAST(analytics AS TEXT) = '[]'")
            ->update(['analytics' => null]);
    }

    /**
     * Not reversible: an empty blob and a never-collected post mean the same
     * thing, and restoring the blob would put the false zeros back.
     */
    public function down(): void {}
};
