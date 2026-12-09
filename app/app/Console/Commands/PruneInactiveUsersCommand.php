<?php

namespace App\Console\Commands;

use App\Actions\DeleteUser;
use App\Mail\Account\InactiveAccountDeletionWarning;
use App\Mail\Internal\InactiveUsersPruned;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Deletes users who stay inactive (see User::scopeInactive()) for
 * GRACE_DAYS after being warned by email. Each run:
 *
 * 1. clears the warning of anyone no longer inactive, so a user who comes
 *    back and later goes quiet again is warned afresh;
 * 2. deletes warned users whose grace period is over, at most
 *    MAX_DELETIONS per run so a bad scope can't empty the table;
 * 3. warns inactive users who haven't been warned yet.
 */
class PruneInactiveUsersCommand extends Command
{
    public const GRACE_DAYS = 14;

    public const MAX_DELETIONS = 50;

    protected $signature = 'users:prune-inactive {--dry-run : Report what would happen without changing anything}';

    protected $description = 'Warn inactive users, then delete them once the grace period ends';

    public function handle(DeleteUser $deleteUser): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $returned = User::query()
            ->whereNotNull('inactivity_warned_at')
            ->whereNotIn('id', User::query()->inactive()->select('id'));

        $due = User::query()
            ->inactive()
            ->where('inactivity_warned_at', '<=', now()->subDays(self::GRACE_DAYS))
            ->orderBy('id')
            ->limit(self::MAX_DELETIONS);

        $unwarned = User::query()->inactive()->whereNull('inactivity_warned_at')->orderBy('id');

        if ($dryRun) {
            $this->components->twoColumnDetail('Warnings to clear', (string) $returned->count());
            $this->components->twoColumnDetail('Users to delete', (string) min($due->count(), self::MAX_DELETIONS));
            $this->components->twoColumnDetail('Users to warn', (string) $unwarned->count());

            return self::SUCCESS;
        }

        $cleared = $returned->update(['inactivity_warned_at' => null]);

        // One user per transaction: a failure must not undo the rest of the night.
        $deleted = [];
        foreach ($due->get() as $user) {
            $deleteUser->handle($user);
            $deleted[] = $user->email;
        }

        $warned = [];
        $unwarned->each(function (User $user) use (&$warned) {
            $user->forceFill(['inactivity_warned_at' => now()])->save();
            Mail::to($user)->queue(new InactiveAccountDeletionWarning($user, now()->addDays(self::GRACE_DAYS)));
            $warned[] = $user->email;
        });

        $this->info(sprintf('Cleared %d, deleted %d, warned %d.', $cleared, count($deleted), count($warned)));

        $admins = config('mail.admin_emails', []);
        if ($admins !== [] && ($warned !== [] || $deleted !== [])) {
            Mail::to($admins)->queue(new InactiveUsersPruned($warned, $deleted));
        }

        return self::SUCCESS;
    }
}
