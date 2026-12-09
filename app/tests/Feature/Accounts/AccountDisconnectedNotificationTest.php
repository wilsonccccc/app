<?php

use App\Mail\Alerts\AccountDisconnected;
use App\Models\Account;
use Illuminate\Support\Facades\Mail;

it('emails the space owner the first time an account becomes disconnected', function () {
    Mail::fake();

    $account = Account::factory()->threads()->create();
    $owner = $account->space->user;

    $account->update(['disconnected_at' => now()]);

    Mail::assertQueued(
        AccountDisconnected::class,
        fn (AccountDisconnected $mail) => $mail->account->is($account) && $mail->hasTo($owner->email),
    );
});

it('does not email again when an already-disconnected account is re-flagged', function () {
    Mail::fake();

    $account = Account::factory()->threads()->create(['disconnected_at' => now()->subDay()]);

    $account->update(['disconnected_at' => now()]);

    Mail::assertNotQueued(AccountDisconnected::class);
});

it('does not email on unrelated account updates', function () {
    Mail::fake();

    $account = Account::factory()->threads()->create();

    $account->update(['display_name' => 'Renamed Account']);

    Mail::assertNotQueued(AccountDisconnected::class);
});

it('does not email when reconnecting clears the disconnected flag', function () {
    Mail::fake();

    $account = Account::factory()->threads()->create(['disconnected_at' => now()]);

    $account->update(['disconnected_at' => null]);

    Mail::assertNotQueued(AccountDisconnected::class);
});
