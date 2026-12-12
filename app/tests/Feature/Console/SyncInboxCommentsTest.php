<?php

use App\Jobs\SyncAccountComments;
use App\Models\Account;
use App\Models\Space;
use Illuminate\Support\Facades\Bus;

it('dispatches sync jobs for every comment-capable account', function () {
    Bus::fake();

    $space = Space::factory()->create();
    $threads = Account::factory()->for($space)->threads()->create();
    $instagram = Account::factory()->for($space)->instagram()->create();
    $facebook = Account::factory()->for($space)->facebook()->create();

    // A different customer's account: reconciliation is no longer owner-scoped.
    $stranger = Account::factory()->threads()->create();

    // Skipped: TikTok registers no CommentDriver.
    Account::factory()->for($space)->tiktok()->create();

    $this->artisan('inbox:sync')->assertSuccessful();

    Bus::assertDispatched(SyncAccountComments::class, fn (SyncAccountComments $job) => $job->account->is($threads));
    Bus::assertDispatched(SyncAccountComments::class, fn (SyncAccountComments $job) => $job->account->is($instagram));
    Bus::assertDispatched(SyncAccountComments::class, fn (SyncAccountComments $job) => $job->account->is($facebook));
    Bus::assertDispatched(SyncAccountComments::class, fn (SyncAccountComments $job) => $job->account->is($stranger));
    Bus::assertDispatchedTimes(SyncAccountComments::class, 4);
});

it('skips disconnected accounts', function () {
    Bus::fake();

    $space = Space::factory()->create();
    Account::factory()->for($space)->threads()->create(['disconnected_at' => now()]);

    $this->artisan('inbox:sync')->assertSuccessful();

    Bus::assertNotDispatched(SyncAccountComments::class);
});

it('skips accounts on a social whose keys are unset', function () {
    disableSocial('threads');

    Bus::fake();

    $space = Space::factory()->create();
    Account::factory()->for($space)->threads()->create();
    $instagram = Account::factory()->for($space)->instagram()->create();

    $this->artisan('inbox:sync')->assertSuccessful();

    Bus::assertDispatched(SyncAccountComments::class, fn (SyncAccountComments $job) => $job->account->is($instagram));
    Bus::assertDispatchedTimes(SyncAccountComments::class, 1);
});
