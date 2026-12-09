<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $this->lockTablesForNormalization();
            $this->assertNoCaseInsensitiveDuplicates();

            foreach (['users', 'organization_invitations'] as $table) {
                DB::table($table)
                    ->whereRaw('email <> LOWER(email)')
                    ->update(['email' => DB::raw('LOWER(email)')]);
            }

            $this->addLowercaseEnforcement();
        });
    }

    public function down(): void
    {
        $this->removeLowercaseEnforcement();

        // Lowercasing an email address is intentionally irreversible.
    }

    private function lockTablesForNormalization(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // Close the gap between collision detection and constraint creation.
            DB::statement('LOCK TABLE users, organization_invitations IN SHARE ROW EXCLUSIVE MODE');
        }
    }

    private function assertNoCaseInsensitiveDuplicates(): void
    {
        $userCollisions = DB::table('users')
            ->selectRaw('LOWER(email) AS normalized_email')
            ->groupByRaw('LOWER(email)')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        $invitationCollisions = DB::table('organization_invitations')
            ->selectRaw('organization_id, LOWER(email) AS normalized_email')
            ->groupBy('organization_id')
            ->groupByRaw('LOWER(email)')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        if ($userCollisions === 0 && $invitationCollisions === 0) {
            return;
        }

        throw new RuntimeException(sprintf(
            'Email normalization aborted: found %d duplicate user email group(s) and %d duplicate organization invitation email group(s), ignoring case. Resolve the duplicates before rerunning this migration.',
            $userCollisions,
            $invitationCollisions,
        ));
    }

    private function addLowercaseEnforcement(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users ADD CONSTRAINT users_email_lowercase CHECK (email = LOWER(email))');
            DB::statement('ALTER TABLE organization_invitations ADD CONSTRAINT organization_invitations_email_lowercase CHECK (email = LOWER(email))');

            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            foreach (['users', 'organization_invitations'] as $table) {
                DB::unprepared(<<<SQL
                    CREATE TRIGGER {$table}_email_lowercase_insert
                    BEFORE INSERT ON {$table}
                    FOR EACH ROW
                    WHEN NEW.email <> LOWER(NEW.email)
                    BEGIN
                        SELECT RAISE(ABORT, '{$table}.email must be lowercase');
                    END
                    SQL);
                DB::unprepared(<<<SQL
                    CREATE TRIGGER {$table}_email_lowercase_update
                    BEFORE UPDATE OF email ON {$table}
                    FOR EACH ROW
                    WHEN NEW.email <> LOWER(NEW.email)
                    BEGIN
                        SELECT RAISE(ABORT, '{$table}.email must be lowercase');
                    END
                    SQL);
            }

            return;
        }

        throw new RuntimeException('Email lowercase enforcement is not implemented for the configured database driver.');
    }

    private function removeLowercaseEnforcement(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_email_lowercase');
            DB::statement('ALTER TABLE organization_invitations DROP CONSTRAINT IF EXISTS organization_invitations_email_lowercase');

            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            foreach (['users', 'organization_invitations'] as $table) {
                DB::statement("DROP TRIGGER IF EXISTS {$table}_email_lowercase_insert");
                DB::statement("DROP TRIGGER IF EXISTS {$table}_email_lowercase_update");
            }
        }
    }
};
