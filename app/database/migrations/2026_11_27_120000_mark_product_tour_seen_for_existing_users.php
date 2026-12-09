<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Stamp everyone already in the app as having seen the product tour. It
 * belongs to a user's first visit, not an announcement: without this it would
 * open over every existing account mid-work. They can still replay it from
 * the user menu.
 *
 * Row by row in PHP rather than a JSON merge in SQL, so the same code runs on
 * Postgres and on the SQLite test database.
 */
return new class extends Migration
{
    public function up(): void
    {
        $seenAt = now()->toISOString();

        DB::table('users')
            ->whereNotNull('onboarded_at')
            ->select(['id', 'metadata'])
            ->chunkById(500, function ($users) use ($seenAt) {
                foreach ($users as $user) {
                    $metadata = json_decode($user->metadata ?? '', true) ?: [];

                    if (isset($metadata['tour_seen_at'])) {
                        continue;
                    }

                    $metadata['tour_seen_at'] = $seenAt;

                    DB::table('users')->where('id', $user->id)->update(['metadata' => json_encode($metadata)]);
                }
            });
    }

    /** Data only, and the stamp is inert without the tour: nothing to undo. */
    public function down(): void {}
};
