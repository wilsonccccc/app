<?php

use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake(['*' => Http::response(['success' => true])]);
});

it('lists accounts for a space', function () {
    $space = Space::factory()->create();
    $records = Account::factory()->count(3)->for($space)->create();
    $otherSpace = Space::factory()->for($space->user)->create();
    Account::factory()->for($otherSpace)->create();
    Account::factory()->count(2)->create(); // other space

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/accounts")
        ->assertSuccessful();

    expect($response->json('data.*.id'))->toEqualCanonicalizing($records->modelKeys());
});

it('returns 403 when listing accounts for another user space', function () {
    $space = Space::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($other)
        ->getJson("/api/spaces/{$space->id}/accounts")
        ->assertForbidden();
});

it('deletes an account', function () {
    $account = Account::factory()->create();

    $this->actingAs($account->space->user)
        ->deleteJson("/api/spaces/{$account->space_id}/accounts/{$account->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('accounts', ['id' => $account->id]);
});

it('returns 403 when deleting another user account', function () {
    $account = Account::factory()->facebook()->create();
    $other = User::factory()->create();

    $this->actingAs($other)
        ->deleteJson("/api/spaces/{$account->space_id}/accounts/{$account->id}")
        ->assertForbidden();

    Http::assertNothingSent();
});

it('member can list accounts but cannot delete them', function () {
    $account = Account::factory()->create();
    $member = User::factory()->create();
    $account->space->members()->attach($member->id, ['permissions' => ['create_posts'], 'joined_at' => now()]);

    $this->actingAs($member)
        ->getJson("/api/spaces/{$account->space_id}/accounts")
        ->assertSuccessful();

    $this->actingAs($member)
        ->deleteJson("/api/spaces/{$account->space_id}/accounts/{$account->id}")
        ->assertForbidden();

    $this->assertDatabaseHas('accounts', ['id' => $account->id]);
});

it('returns 401 for unauthenticated requests', function () {
    $space = Space::factory()->create();

    $this->getJson("/api/spaces/{$space->id}/accounts")->assertUnauthorized();
});

it('deletes only the target account, leaving siblings of the same social', function () {
    $space = Space::factory()->create();
    $pages = Account::factory()->count(3)->for($space)->facebook()->create();
    $threads = Account::factory()->for($space)->threads()->create();
    $foreign = Account::factory()->facebook()->create();

    $target = $pages->first();

    $this->actingAs($space->user)
        ->deleteJson("/api/spaces/{$space->id}/accounts/{$target->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('accounts', ['id' => $target->id]);

    foreach ($pages->skip(1) as $page) {
        $this->assertDatabaseHas('accounts', ['id' => $page->id]);
    }
    $this->assertDatabaseHas('accounts', ['id' => $threads->id]);
    $this->assertDatabaseHas('accounts', ['id' => $foreign->id]);
});

it('unsubscribes the last connection on disconnect', function (string $social, string $host) {
    $account = Account::factory()->{$social}()->create();

    $this->actingAs($account->space->user)
        ->deleteJson("/api/spaces/{$account->space_id}/accounts/{$account->id}")
        ->assertNoContent();

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->method() === 'DELETE'
        && $request->url() === $host.($social === 'facebook' ? $account->sid : 'me').'/subscribed_apps'
        && $request['access_token'] === json_decode($account->session, true)['access_token']);
    $this->assertDatabaseMissing('accounts', ['id' => $account->id]);
})->with([
    ['facebook', 'https://graph.facebook.com/v22.0/'],
    ['instagram', 'https://graph.instagram.com/v22.0/'],
]);

it('preserves subscriptions used by another workspace', function (string $social) {
    $account = Account::factory()->{$social}()->create();
    $other = Account::factory()->{$social}()->create(['sid' => $account->sid]);

    $this->actingAs($account->space->user)
        ->deleteJson("/api/spaces/{$account->space_id}/accounts/{$account->id}")
        ->assertNoContent();

    Http::assertNothingSent();
    $this->assertDatabaseHas('accounts', ['id' => $other->id]);
})->with(['facebook', 'instagram']);

it('still disconnects when the platform refuses or cannot receive unsubscribe', function (string $failure) {
    Http::fake(['*' => $failure === 'connection'
        ? Http::failedConnection()
        : Http::response(['error' => ['message' => 'Token revoked']], 400)]);
    $account = Account::factory()->facebook()->create();

    $this->actingAs($account->space->user)
        ->deleteJson("/api/spaces/{$account->space_id}/accounts/{$account->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('accounts', ['id' => $account->id]);
})->with(['connection', 'revoked']);
