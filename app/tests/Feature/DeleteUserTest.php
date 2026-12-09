<?php

use App\Actions\DeleteUser;
use App\Jobs\RemoveFromMailingList;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Cashier\Subscription;

it('deletes many users and their subscriptions in one statement per table', function () {
    config(['services.resend.segment_id' => 'seg_123']);
    Queue::fake();

    $users = User::factory()->count(5)->create();
    $kept = User::factory()->create();

    $users->push($kept)->each(fn (User $user) => $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.$user->id,
        'stripe_status' => 'canceled',
    ]));
    $users->pop();

    DB::flushQueryLog();
    DB::enableQueryLog();

    app(DeleteUser::class)->handleMany($users);

    $deletes = collect(DB::getQueryLog())->pluck('query')
        ->filter(fn (string $query): bool => str_starts_with($query, 'delete'));

    DB::disableQueryLog();

    expect($deletes)->toHaveCount(2)
        ->and(User::pluck('id')->all())->toBe([$kept->id])
        ->and(Subscription::pluck('user_id')->all())->toBe([$kept->id]);

    Queue::assertPushed(RemoveFromMailingList::class, 5);
    $users->each(fn (User $user) => Queue::assertPushed(
        RemoveFromMailingList::class,
        fn (RemoveFromMailingList $job) => $job->email === $user->email,
    ));
});

it('queues contact removal only once the deletion commits', function () {
    config(['services.resend.segment_id' => 'seg_123']);
    Queue::fake();

    $users = User::factory()->count(2)->create();

    try {
        DB::transaction(function () use ($users) {
            app(DeleteUser::class)->handleMany($users);

            throw new RuntimeException('caller rolls back');
        });
    } catch (RuntimeException) {
    }

    expect(User::whereKey($users->modelKeys())->count())->toBe(2);
    Queue::assertNotPushed(RemoveFromMailingList::class);
});

it('does nothing for an empty set', function () {
    Queue::fake();

    app(DeleteUser::class)->handleMany(collect());

    Queue::assertNothingPushed();
});
