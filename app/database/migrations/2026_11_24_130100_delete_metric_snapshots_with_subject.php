<?php

use App\Models\Account;
use App\Models\Post;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Snapshots are polymorphic, so no foreign key can cascade them. The model
     * deleting hooks missed every database cascade (user, space, account
     * deletes) and the weekly sweep left them for days. Triggers delete them
     * with their post or account on every path; this clears the backlog.
     *
     * The subject types are baked into the triggers: adding a morph map
     * needs a migration that recreates them.
     */
    public function up(): void
    {
        $subjects = ['posts' => (new Post)->getMorphClass(), 'accounts' => (new Account)->getMorphClass()];

        // Backlog first: CREATE TRIGGER locks posts/accounts until commit.
        foreach ($subjects as $table => $type) {
            DB::table('metric_snapshots')
                ->where('subject_type', $type)
                ->whereNotExists(fn ($query) => $query
                    ->from($table)
                    ->whereColumn("{$table}.id", 'metric_snapshots.subject_id'))
                ->delete();
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                create function delete_metric_snapshots() returns trigger language plpgsql as $$
                begin
                    delete from metric_snapshots
                    where subject_type = TG_ARGV[0] and subject_id in (select id from deleted_rows);
                    return null;
                end $$;
                SQL);
        }

        foreach ($subjects as $table => $type) {
            DB::unprepared($this->trigger($table, $type));
        }
    }

    /**
     * Without the triggers, only the weekly analytics:prune-snapshots sweep
     * removes snapshots of deleted subjects.
     */
    public function down(): void
    {
        foreach (['posts', 'accounts'] as $table) {
            DB::unprepared(DB::getDriverName() === 'pgsql'
                ? "drop trigger if exists {$table}_delete_metric_snapshots on {$table}"
                : "drop trigger if exists {$table}_delete_metric_snapshots");
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('drop function if exists delete_metric_snapshots()');
        }
    }

    private function trigger(string $table, string $type): string
    {
        $quoted = DB::getPdo()->quote($type);

        // One statement per delete on Postgres, so a cascade removing
        // thousands of posts clears their snapshots in a single pass.
        return DB::getDriverName() === 'pgsql'
            ? "create trigger {$table}_delete_metric_snapshots after delete on {$table}
               referencing old table as deleted_rows for each statement
               execute function delete_metric_snapshots({$quoted})"
            : "create trigger {$table}_delete_metric_snapshots after delete on {$table} for each row begin
               delete from metric_snapshots where subject_type = {$quoted} and subject_id = old.id;
               end";
    }
};
