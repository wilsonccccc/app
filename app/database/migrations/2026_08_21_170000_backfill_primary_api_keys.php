<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Every account that predates the API key gets one here, so the settings
     * screen can read the key rather than mint it. Provisioning used to happen
     * on view, which made a GET write; with this backfill behind it and
     * User::created ahead of it, the read path has nothing left to create.
     *
     * Chunked because it mints a token per user, and idempotent because
     * ensurePrimaryApiToken() returns any key that already exists.
     */
    public function up(): void
    {
        User::query()
            ->whereDoesntHave('tokens', fn ($query) => $query->where('is_primary', true))
            ->chunkById(100, function ($users) {
                foreach ($users as $user) {
                    $user->ensurePrimaryApiToken();
                }
            });
    }

    /**
     * Irreversible on purpose: the keys are live credentials by the time this
     * could run, and deleting them would break whatever is already using them.
     */
    public function down(): void {}
};
