<?php

use App\Models\Account;
use App\Models\MetricSnapshot;
use App\Models\Post;
use App\Models\Space;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where the `analytics_fetched_at` backfill runs, and what it costs.
 *
 * It used to run inside the up() that adds the column. Laravel wraps a
 * migration in a transaction and Postgres holds the ALTER TABLE's ACCESS
 * EXCLUSIVE lock on `accounts` until that transaction commits, so a per-account
 * loop inside it made every reader of the table — space resolution, account
 * lists, the publish and analytics jobs — queue behind the whole backfill for
 * the length of a deploy. The rules for reading the evidence on disk are
 * unchanged and pinned by CollectionHealthTest; what is pinned here is that the
 * work happens after the lock is released, and in a handful of statements.
 */
beforeEach(function () {
    $this->freezeTime();

    $this->space = Space::factory()->create();
});

function backfillMigration(): Migration
{
    return require database_path('migrations/2026_07_25_152400_backfill_analytics_fetched_at_on_accounts.php');
}

function unstampedAccount(): Account
{
    return Account::factory()->threads()->for(test()->space)->create(['analytics_fetched_at' => null]);
}

function collectedPost(Account $account, array $attributes = []): Post
{
    return Post::factory()
        ->published()
        ->for($account->space->user)
        ->for($account)
        ->create([
            'published_at' => now()->subDay(),
            'analytics' => ['views' => 5],
            'metadata' => ['platform_id' => 'platform-1'],
            ...$attributes,
        ]);
}

it('stamps the accounts from a migration that runs after the schema change', function () {
    $account = unstampedAccount();
    $post = collectedPost($account);

    MetricSnapshot::factory()->create([
        'subject_type' => $post->getMorphClass(),
        'subject_id' => $post->id,
        'date' => now()->subDays(3)->toDateString(),
    ]);

    backfillMigration()->up();

    expect($account->fresh()->analytics_fetched_at?->toDateString())
        ->toBe(now()->subDays(3)->toDateString());
});

it('adds the column without stamping a single row behind the lock', function () {
    $account = unstampedAccount();

    collectedPost($account, ['updated_at' => now()->subDays(5)]);

    Schema::table('accounts', function (Blueprint $table): void {
        $table->dropColumn(['analytics_metric_health', 'analytics_fetched_at']);
    });

    (require database_path('migrations/2026_07_25_152334_add_analytics_health_to_accounts_table.php'))->up();

    expect(Schema::hasColumn('accounts', 'analytics_fetched_at'))->toBeTrue()
        ->and($account->fresh()->analytics_fetched_at)->toBeNull();
});

/**
 * The loop this replaces asked two questions per account and wrote one row per
 * account: 602 statements for 300 accounts, every one of them inside the lock.
 * A chunk now costs its evidence plus one write per distinct stamp.
 */
it('reads a whole chunk of accounts in a handful of statements', function () {
    $snapshotDate = now()->subDays(2)->toDateString();
    $writtenAt = now()->subDays(6);

    $stamped = collect(range(1, 20))->map(function () use ($snapshotDate): Account {
        $account = unstampedAccount();

        MetricSnapshot::factory()->create([
            'subject_type' => $account->getMorphClass(),
            'subject_id' => $account->id,
            'date' => $snapshotDate,
            'metrics' => ['followers' => 10],
        ]);

        return $account;
    });

    $fallback = collect(range(1, 5))->map(function () use ($writtenAt): Account {
        $account = unstampedAccount();

        collectedPost($account, ['updated_at' => $writtenAt]);

        return $account;
    });

    $untouched = unstampedAccount();

    DB::flushQueryLog();
    DB::enableQueryLog();

    backfillMigration()->up();

    $queries = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($queries)->toBeLessThan(15)
        ->and($stamped->every(fn (Account $account): bool => $account->fresh()->analytics_fetched_at?->toDateString() === $snapshotDate))->toBeTrue()
        ->and($fallback->every(fn (Account $account): bool => $account->fresh()->analytics_fetched_at?->toDateTimeString() === $writtenAt->toDateTimeString()))->toBeTrue()
        ->and($untouched->fresh()->analytics_fetched_at)->toBeNull();
});

/**
 * A backfill is not something the user did to the account, and a deploy that
 * dies halfway has to be safe to repeat.
 */
it('neither touches updated_at nor moves a stamp it has already written', function () {
    $account = unstampedAccount();
    $post = collectedPost($account);

    MetricSnapshot::factory()->create([
        'subject_type' => $post->getMorphClass(),
        'subject_id' => $post->id,
        'date' => now()->subDays(4)->toDateString(),
    ]);

    $touchedAt = $account->updated_at;

    backfillMigration()->up();

    $stamped = $account->fresh();

    MetricSnapshot::factory()->create([
        'subject_type' => $post->getMorphClass(),
        'subject_id' => $post->id,
        'date' => now()->toDateString(),
    ]);

    backfillMigration()->up();

    expect($stamped->updated_at->toDateTimeString())->toBe($touchedAt->toDateTimeString())
        ->and($account->fresh()->analytics_fetched_at->eq($stamped->analytics_fetched_at))->toBeTrue();
});

/**
 * The account-scope stamp added the day after repeats the same shape, for the
 * same reason: its ALTER TABLE takes the same ACCESS EXCLUSIVE lock, so the
 * backfill runs from the migration that follows it, and reads its evidence a
 * chunk at a time instead of an account at a time. What differs is the evidence
 * itself — only a snapshot the account filed against itself speaks for this
 * scope, which CollectionHealthTest pins.
 */
function accountStampSchemaMigration(): Migration
{
    return require database_path('migrations/2026_07_26_091500_add_analytics_account_fetched_at_to_accounts_table.php');
}

function accountStampBackfillMigration(): Migration
{
    return require database_path('migrations/2026_07_26_091501_backfill_analytics_account_fetched_at_on_accounts.php');
}

function unstampedAccountScope(array $attributes = []): Account
{
    return Account::factory()->threads()->for(test()->space)->create([
        'analytics_fetched_at' => now(),
        'analytics_account_fetched_at' => null,
        ...$attributes,
    ]);
}

function accountSnapshot(Account $account, string $date): MetricSnapshot
{
    return MetricSnapshot::factory()->create([
        'subject_type' => $account->getMorphClass(),
        'subject_id' => $account->id,
        'date' => $date,
        'metrics' => ['followers' => 10],
    ]);
}

it('stamps the account scope from a migration that runs after the schema change', function () {
    $account = unstampedAccountScope();

    accountSnapshot($account, now()->subDays(3)->toDateString());

    accountStampBackfillMigration()->up();

    expect($account->fresh()->analytics_account_fetched_at?->toDateString())
        ->toBe(now()->subDays(3)->toDateString());
});

it('adds the account-scope column without stamping a single row behind the lock', function () {
    $account = unstampedAccountScope();

    accountSnapshot($account, now()->subDays(3)->toDateString());

    Schema::table('accounts', function (Blueprint $table): void {
        $table->dropColumn('analytics_account_fetched_at');
    });

    accountStampSchemaMigration()->up();

    expect(Schema::hasColumn('accounts', 'analytics_account_fetched_at'))->toBeTrue()
        ->and($account->fresh()->analytics_account_fetched_at)->toBeNull();
});

/**
 * The loop this replaces asked for one MAX(date) per account and wrote one row
 * per account, all of it inside the lock. A chunk now costs one grouped read
 * plus one write per distinct stamp, and has to land the same value it did
 * before: the latest day the account snapshotted itself, at midnight.
 */
it('writes a whole chunk of account stamps in a handful of statements', function () {
    $collectedOn = now()->subDays(2)->toDateString();

    $stamped = collect(range(1, 20))->map(function () use ($collectedOn): Account {
        $account = unstampedAccountScope();

        accountSnapshot($account, now()->subDays(9)->toDateString());
        accountSnapshot($account, $collectedOn);

        return $account;
    });

    $unsnapshotted = unstampedAccountScope();

    $keptAt = now()->subDays(30);
    $kept = unstampedAccountScope(['analytics_account_fetched_at' => $keptAt]);

    accountSnapshot($kept, now()->toDateString());

    DB::flushQueryLog();
    DB::enableQueryLog();

    accountStampBackfillMigration()->up();

    $queries = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($queries)->toBeLessThan(10)
        ->and($stamped->every(fn (Account $account): bool => $account->fresh()->analytics_account_fetched_at?->toDateTimeString() === Carbon::parse($collectedOn)->startOfDay()->toDateTimeString()))->toBeTrue()
        ->and($unsnapshotted->fresh()->analytics_account_fetched_at)->toBeNull()
        ->and($kept->fresh()->analytics_account_fetched_at->toDateTimeString())->toBe($keptAt->toDateTimeString());
});

/**
 * A backfill is not something the user did to the account, and a deploy that
 * dies halfway has to be safe to repeat.
 */
it('neither touches updated_at nor moves an account stamp it has already written', function () {
    $account = unstampedAccountScope(['updated_at' => now()->subDays(10)]);

    accountSnapshot($account, now()->subDays(4)->toDateString());

    $touchedAt = $account->updated_at;

    accountStampBackfillMigration()->up();

    $stamped = $account->fresh();

    accountSnapshot($account, now()->toDateString());

    accountStampBackfillMigration()->up();

    expect($stamped->updated_at->toDateTimeString())->toBe($touchedAt->toDateTimeString())
        ->and($stamped->analytics_account_fetched_at->toDateString())->toBe(now()->subDays(4)->toDateString())
        ->and($account->fresh()->analytics_account_fetched_at->eq($stamped->analytics_account_fetched_at))->toBeTrue();
});
