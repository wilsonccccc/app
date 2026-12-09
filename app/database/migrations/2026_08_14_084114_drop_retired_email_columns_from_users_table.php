<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drops the columns left behind by the in-app lifecycle emails, now that
 * subscription state lives in Resend and the welcome and nudges are sent by
 * Automations rather than by the app.
 *
 * `lifecycle_emails_opt_out` and `activation_nudge_sent_at` come from an
 * abandoned first attempt whose migration was deleted rather than rolled back,
 * so they exist on some databases and not others. Every column is checked
 * before it is touched, which also makes a partial re-run safe.
 */
return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $columns = [
        'email_preferences',
        'digest_last_sent_at',
        'connect_nudge_sent_at',
        'first_post_nudge_sent_at',
        'lifecycle_emails_opt_out',
        'activation_nudge_sent_at',
    ];

    public function up(): void
    {
        $present = array_values(array_filter(
            $this->columns,
            fn (string $column): bool => Schema::hasColumn('users', $column),
        ));

        if ($present === []) {
            return;
        }

        Schema::table('users', function (Blueprint $table) use ($present) {
            $table->dropColumn($present);
        });
    }

    /**
     * Restores the shape, never the data: the preferences and the sent-at
     * stamps are gone for good once this migration has run.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'email_preferences')) {
                $table->json('email_preferences')->nullable();
            }

            if (! Schema::hasColumn('users', 'lifecycle_emails_opt_out')) {
                $table->boolean('lifecycle_emails_opt_out')->default(false);
            }

            foreach (['digest_last_sent_at', 'connect_nudge_sent_at', 'first_post_nudge_sent_at', 'activation_nudge_sent_at'] as $column) {
                if (! Schema::hasColumn('users', $column)) {
                    $table->timestamp($column)->nullable();
                }
            }
        });
    }
};
