<?php

use App\Actions\DeleteUser;
use App\Models\Account;
use App\Models\MetricSnapshot;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function snapshotFor(Post|Account $subject): MetricSnapshot
{
    return $subject->snapshots()->create(['date' => now()->startOfDay(), 'metrics' => ['views' => 1]]);
}

it('deletes snapshots with a deleted post or account', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->published()->create();
    snapshotFor($post);
    snapshotFor($account);

    $post->delete();
    expect(MetricSnapshot::count())->toBe(1);

    $account->delete();
    expect(MetricSnapshot::count())->toBe(0);
});

it('deletes snapshots removed by a database cascade', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->published()->create();
    snapshotFor($post);
    snapshotFor($account);

    $other = Account::factory()->threads()->create();
    $kept = snapshotFor($other);

    User::query()->whereKey($space->user_id)->delete();

    expect(MetricSnapshot::pluck('id')->all())->toBe([$kept->id]);
});

it('deletes subscription items with their subscription', function () {
    $user = User::factory()->create();
    $subscription = $user->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_1', 'stripe_status' => 'active',
    ]);
    $subscription->items()->create([
        'stripe_id' => 'si_1', 'stripe_product' => 'prod_1', 'stripe_price' => 'price_1', 'quantity' => 1,
    ]);

    app(DeleteUser::class)->handle($user);

    expect(DB::table('subscription_items')->count())->toBe(0);
});
