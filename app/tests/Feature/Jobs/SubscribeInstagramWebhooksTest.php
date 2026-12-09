<?php

use App\Jobs\SubscribeInstagramWebhooks;
use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use App\Services\OAuth\OAuthState;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

it('subscribes the account to instagram comment webhooks', function () {
    Http::fake([
        'graph.instagram.com/v22.0/me/subscribed_apps' => Http::response(['success' => true]),
    ]);

    $account = Account::factory()->instagram()->create([
        'session' => json_encode(['access_token' => 'ig-token']),
    ]);

    (new SubscribeInstagramWebhooks($account))->handle();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/me/subscribed_apps')
        && ($request->data()['subscribed_fields'] ?? null) === 'comments'
        && ($request->data()['access_token'] ?? null) === 'ig-token'
    );
});

it('does not throw when the token lacks the comments scope', function () {
    Http::fake([
        'graph.instagram.com/v22.0/me/subscribed_apps' => Http::response(['error' => ['code' => 200]], 403),
    ]);

    $account = Account::factory()->instagram()->create([
        'session' => json_encode(['access_token' => 'ig-token']),
    ]);

    (new SubscribeInstagramWebhooks($account))->handle();

    Http::assertSentCount(1);
});

it('skips non-instagram and disconnected accounts', function () {
    Http::fake();

    (new SubscribeInstagramWebhooks(Account::factory()->threads()->create()))->handle();
    (new SubscribeInstagramWebhooks(Account::factory()->instagram()->create([
        'disconnected_at' => now(),
    ])))->handle();

    Http::assertNothingSent();
});

it('is queued when an instagram account connects', function () {
    Storage::fake('s3');
    Queue::fake();

    $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');

    Http::fake([
        'api.instagram.com/oauth/access_token' => Http::response(['access_token' => 'short-token']),
        'graph.instagram.com/access_token*' => Http::response([
            'access_token' => 'long-token',
            'expires_in' => 5184000,
        ]),
        'graph.instagram.com/v22.0/me*' => Http::response([
            'id' => 'ig-user-9',
            'username' => 'connected',
            'profile_picture_url' => 'https://example.com/avatar.jpg',
        ]),
        'example.com/avatar.jpg' => Http::response($pixel),
    ]);

    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();

    $state = OAuthState::encode('instagram', $space->id, $user->id);

    $this->actingAs($user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertSessionHas('oauth_success');

    Queue::assertPushed(SubscribeInstagramWebhooks::class);
});
