<?php

use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Services\OAuth\OAuthState;
use App\Support\SettingsPanel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

function flashedEvents(): array
{
    return session('ph_events', []);
}

it('flashes signed_up on email signup', function () {
    $this->post('/signup', [
        'name' => 'Test User',
        'email' => 'new@example.com',
        'password' => 'password123',
    ])->assertRedirect('/paywall');

    $events = flashedEvents();

    expect($events)->toHaveCount(1);
    expect($events[0]['id'])->toBeString();
    expect($events[0]['name'])->toBe('signed_up');
    expect($events[0]['properties'])->toBe(['method' => 'email']);
});

it('flashes account_connected with first=true on first oauth callback', function () {
    Storage::fake('s3');
    Queue::fake();

    $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');

    Http::fake([
        'graph.threads.net/oauth/access_token' => Http::response(['access_token' => 'short-token']),
        'graph.threads.net/access_token*' => Http::response(['access_token' => 'long-token', 'expires_in' => 5184000]),
        'graph.threads.net/v1.0/me*' => Http::response([
            'id' => '12345',
            'username' => 'testuser',
            'threads_profile_picture_url' => 'https://example.com/avatar.jpg',
        ]),
        'example.com/avatar.jpg' => Http::response($pixel),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('threads', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts());

    $events = flashedEvents();

    expect($events)->toHaveCount(1);
    expect($events[0]['name'])->toBe('account_connected');
    expect($events[0]['properties'])->toBe(['social' => 'threads', 'first' => true]);
});

it('flashes post_created with first=true then first=false via web', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    $payload = fn (string $content) => [
        'at' => now()->addHour()->getTimestampMs(),
        'is_draft' => false,
        'space_id' => $space->id,
        'items' => [
            [
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => $content],
            ],
        ],
    ];

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->post("/spaces/{$space->id}/posts", $payload('First ever'))
        ->assertRedirect();

    $events = flashedEvents();
    expect($events)->toHaveCount(1);
    expect($events[0]['name'])->toBe('post_created');
    expect($events[0]['properties'])->toBe(['first' => true, 'count' => 1, 'status' => 'scheduled']);

    $this->flushSession();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->post("/spaces/{$space->id}/posts", $payload('Second'))
        ->assertRedirect();

    $events = flashedEvents();
    expect($events[0]['properties'])->toBe(['first' => false, 'count' => 1, 'status' => 'scheduled']);
});

it('flashes post_created with draft status', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);
    Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->post("/spaces/{$space->id}/posts", [
            'is_draft' => true,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'threads',
                    'main' => ['content' => 'Draft'],
                ],
            ],
        ])
        ->assertRedirect();

    $events = flashedEvents();
    expect($events[0]['properties'])->toBe(['first' => false, 'count' => 1, 'status' => 'draft']);
});

it('does not flash events on stateless api requests', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'threads',
                    'main' => ['content' => 'Via API'],
                ],
            ],
        ])
        ->assertCreated();
});

it('shares ph_events in inertia flash props', function () {
    $user = \App\Models\User::factory()->withoutPlan()->trialEnded()->create();
    $user->spaces()->create(['name' => 'Test Space', 'organization_id' => $user->currentOrganization()->id]);

    $this->actingAs($user)
        ->withSession(['ph_events' => [['id' => 'abc', 'name' => 'signed_up', 'properties' => ['method' => 'email']]]])
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('flash.ph_events.0.id', 'abc')
            ->where('flash.ph_events.0.name', 'signed_up')
        );
});
