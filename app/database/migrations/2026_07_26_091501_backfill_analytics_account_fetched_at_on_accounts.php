<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Laravel opens a transaction around a migration wherever the grammar
     * supports one. This one must run without it: Postgres holds the ACCESS
     * EXCLUSIVE lock taken by the ALTER TABLE that added
     * `analytics_account_fetched_at` until that statement's transaction
     * commits, and a backfill sharing the transaction keeps every reader of
     * `accounts` — space resolution, account lists, the publish and analytics
     * jobs — waiting for the whole loop. Wrapping the writes in a transaction
     * of their own would only trade the table lock for a pile of row locks held
     * just as long.
     */
    public $withinTransaction = false;

    /**
     * The stamp is written by the migration that added the column, which is
     * where the rules for reading the evidence on disk are documented. This
     * migration exists only to move WHEN that happens: after the lock is gone.
     * Re-running it is a no-op, so an interrupted deploy can simply migrate
     * again.
     */
    public function up(): void
    {
        (require __DIR__.'/2026_07_26_091500_add_analytics_account_fetched_at_to_accounts_table.php')
            ->backfillAccountFetchedAt();
    }

    /**
     * Nothing to undo. The column this fills is dropped by the migration that
     * added it, and blanking the stamps before then would only re-create the
     * state the backfill exists to prevent — every account that has been
     * snapshotting followers for months reading as never having collected them.
     */
    public function down(): void {}
};
