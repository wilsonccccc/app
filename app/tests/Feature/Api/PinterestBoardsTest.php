<?php

use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Http;

it('returns boards for a pinterest account', function () {
    Http::fake([
        'api.pinterest.com/v5/boards' => Http::response([
            'items' => [
                [
                    'id' => 'board-1',
                    'name' => 'Recipes',
                    'description' => 'Favorite recipes',
                    'media' => ['image_cover_url' => 'https://i.pinimg.com/cover.jpg'],
                ],
                [
                    'id' => 'board-2',
                    'name' => 'Travel',
                    'description' => null,
                    'media' => [],
                ],
            ],
        ]),
    ]);

    $user = User::factory()->create();
    $space = Space::factory()->create(['user_id' => $user->id]);
    $account = Account::factory()->pinterest()->create(['space_id' => $space->id]);

    $response = $this->actingAs($user)
        ->getJson("/spaces/{$space->id}/accounts/{$account->id}/boards");

    $response->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', 'board-1')
        ->assertJsonPath('data.0.name', 'Recipes')
        ->assertJsonPath('data.1.id', 'board-2');
});

it('cannot load boards through a different editable space', function () {
    Http::fake();

    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $otherSpace = Space::factory()->for($user)->create();
    $foreignAccount = Account::factory()->pinterest()->for($otherSpace)->create();

    $this->actingAs($user)
        ->getJson("/spaces/{$space->id}/accounts/{$foreignAccount->id}/boards")
        ->assertNotFound();

    Http::assertNothingSent();
});
