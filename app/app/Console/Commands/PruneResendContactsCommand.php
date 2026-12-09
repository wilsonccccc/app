<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ResendSegment;
use Illuminate\Console\Command;
use Resend\Laravel\Facades\Resend;

/**
 * Deletes Resend contacts that no longer match a user in this database, which
 * is how test signups made against a shared API key get cleaned out.
 *
 * The keep-list is whatever database this process is connected to, so running
 * it against the wrong one deletes every legitimate contact. Hence: a dry run
 * unless --delete is passed, a refusal outside production unless --force, and a
 * printed count to confirm before anything is removed.
 *
 * Listing is scoped to the configured segment, so contacts added by any other
 * route are never candidates. Deletion itself is global — Resend has no
 * "remove from segment" — so a pruned contact is gone from the account.
 */
class PruneResendContactsCommand extends Command
{
    protected $signature = 'resend:prune-contacts
        {--delete : Actually delete, instead of reporting what would go}
        {--force : Allow running outside production}';

    protected $description = 'Delete Resend contacts with no matching user in this database';

    public function handle(ResendSegment $segment): int
    {
        if (blank(config('services.resend.segment_id'))) {
            $this->components->error('No RESEND_SEGMENT_ID configured, so there is no segment to prune.');

            return self::FAILURE;
        }

        if (! app()->isProduction() && ! $this->option('force')) {
            $this->components->error(
                'Refusing to run outside production: the keep-list comes from this database. '
                .'Run it on the production app, or pass --force if you are certain.'
            );

            return self::FAILURE;
        }

        $known = User::query()->pluck('email')
            ->map(fn (string $email): string => mb_strtolower($email))
            ->all();

        if ($known === []) {
            $this->components->error('This database has no users, which would delete every contact.');

            return self::FAILURE;
        }

        $contacts = $segment->contacts();

        $stale = array_filter(
            $contacts,
            fn (array $contact): bool => ! in_array(mb_strtolower($contact['email']), $known, true),
        );

        $this->components->twoColumnDetail('Users in this database', (string) count($known));
        $this->components->twoColumnDetail('Contacts in the segment', (string) count($contacts));
        $this->components->twoColumnDetail('Contacts with no user', (string) count($stale));

        if ($stale === []) {
            $this->components->info('Nothing to prune.');

            return self::SUCCESS;
        }

        $this->newLine();

        foreach ($stale as $contact) {
            $this->line('  '.$contact['email']);
        }

        if (! $this->option('delete')) {
            $this->newLine();
            $this->components->info('Dry run. Re-run with --delete to remove these.');

            return self::SUCCESS;
        }

        foreach ($stale as $contact) {
            Resend::contacts()->remove($contact['id']);
        }

        $this->components->info('Deleted '.count($stale).' contacts.');

        return self::SUCCESS;
    }
}
