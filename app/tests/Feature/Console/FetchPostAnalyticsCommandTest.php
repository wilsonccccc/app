<?php

use App\Jobs\FetchPostAnalytics;
use App\Models\Account;
use Illuminate\Support\Facades\Queue;

it('dispatches analytics jobs for active accounts with supported socials', function () {
    Queue::fake();

    Account::factory()->threads()->create();
    Account::factory()->threads()->create();

    $this->artisan('analytics:fetch')
        ->expectsOutputToContain('Dispatched 2 analytics job(s)')
        ->assertSuccessful();

    Queue::assertPushed(FetchPostAnalytics::class, 2);
});

it('dispatches analytics jobs for instagram accounts', function () {
    Queue::fake();

    Account::factory()->instagram()->create();

    $this->artisan('analytics:fetch')
        ->expectsOutputToContain('Dispatched 1 analytics job(s)')
        ->assertSuccessful();

    Queue::assertPushed(FetchPostAnalytics::class, 1);
});

it('skips disconnected accounts', function () {
    Queue::fake();

    Account::factory()->threads()->create(['disconnected_at' => now()->subDay()]);
    Account::factory()->threads()->create();

    $this->artisan('analytics:fetch')
        ->expectsOutputToContain('Dispatched 1 analytics job(s)')
        ->assertSuccessful();

    Queue::assertPushed(FetchPostAnalytics::class, 1);
});

it('skips accounts with unsupported socials', function () {
    Queue::fake();

    Account::factory()->create(['social' => 'twitter', 'is_active' => true]);
    Account::factory()->threads()->create();

    $this->artisan('analytics:fetch')
        ->expectsOutputToContain('Dispatched 1 analytics job(s)')
        ->assertSuccessful();

    Queue::assertPushed(FetchPostAnalytics::class, 1);
});
