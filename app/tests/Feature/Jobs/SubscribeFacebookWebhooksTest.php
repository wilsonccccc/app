<?php

use App\Jobs\SubscribeFacebookWebhooks;
use App\Models\Account;
use App\Models\Space;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

it('subscribes the page to facebook feed webhooks', function () {
    Http::fake([
        'graph.facebook.com/v22.0/page-1/subscribed_apps' => Http::response(['success' => true]),
    ]);

    $account = Account::factory()->facebook()->create([
        'sid' => 'page-1',
        'session' => json_encode(['access_token' => 'page-token']),
    ]);

    (new SubscribeFacebookWebhooks($account))->handle();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/page-1/subscribed_apps')
        && ($request->data()['subscribed_fields'] ?? null) === 'feed'
        && ($request->data()['access_token'] ?? null) === 'page-token'
    );
});

it('does not throw when the token lacks the metadata scope', function () {
    Http::fake([
        'graph.facebook.com/v22.0/page-1/subscribed_apps' => Http::response(['error' => ['code' => 200]], 403),
    ]);

    $account = Account::factory()->facebook()->create([
        'sid' => 'page-1',
        'session' => json_encode(['access_token' => 'page-token']),
    ]);

    (new SubscribeFacebookWebhooks($account))->handle();

    Http::assertSentCount(1);
});

it('skips non-facebook and disconnected accounts', function () {
    Http::fake();

    (new SubscribeFacebookWebhooks(Account::factory()->threads()->create()))->handle();
    (new SubscribeFacebookWebhooks(Account::factory()->facebook()->create([
        'disconnected_at' => now(),
    ])))->handle();

    Http::assertNothingSent();
});

it('is queued when a facebook page is imported', function () {
    Storage::fake('s3');
    Queue::fake();

    $space = Space::factory()->create();
    $token = 'tok-subscribe-fb';

    Cache::put("oauth_import:{$token}", [
        'user_id' => $space->user->id,
        'space_id' => $space->id,
        'social' => 'facebook',
        'pages' => [
            [
                'id' => 'page-9',
                'name' => 'Page Nine',
                'access_token' => 'page-token-9',
                'picture' => null,
                'expires_in' => 5184000,
            ],
        ],
        'redirect_to' => null,
    ], now()->addMinutes(10));

    $this->actingAs($space->user)
        ->post("/oauth/import/{$token}", ['selected_sids' => ['page-9']])
        ->assertRedirect();

    Queue::assertPushed(SubscribeFacebookWebhooks::class, fn (SubscribeFacebookWebhooks $job) => $job->account->sid === 'page-9');
});
