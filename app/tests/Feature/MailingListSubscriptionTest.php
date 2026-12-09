<?php

use App\Actions\DeleteUser;
use App\Jobs\RemoveFromMailingList;
use App\Jobs\SubscribeToMailingList;
use App\Models\User;
use App\Services\ResendEvents;
use App\Services\ResendSegment;
use Illuminate\Support\Facades\Queue;

it('queues a mailing list subscription when a user signs up and a segment is configured', function () {
    config(['services.resend.segment_id' => 'seg_123']);
    Queue::fake();

    $user = User::factory()->create();

    Queue::assertPushed(
        SubscribeToMailingList::class,
        fn (SubscribeToMailingList $job) => $job->user->is($user),
    );
});

it('does not queue a mailing list subscription when no segment is configured', function () {
    config(['services.resend.segment_id' => null]);
    Queue::fake();

    User::factory()->create();

    Queue::assertNotPushed(SubscribeToMailingList::class);
});

it('subscribes the user to the segment when the job runs', function () {
    $user = User::factory()->create();

    $this->mock(ResendSegment::class)
        ->shouldReceive('subscribe')
        ->once()
        ->with(Mockery::on(fn (User $u) => $u->is($user)));

    (new SubscribeToMailingList($user))->handle(app(ResendSegment::class), app(ResendEvents::class));
});

it('queues contact removal when a user is deleted, single or bulk', function () {
    config(['services.resend.segment_id' => 'seg_123']);
    Queue::fake();
    $admin = User::factory()->admin()->create();
    $single = User::factory()->create(['email' => 'single@example.com']);
    $bulk = User::factory()->create(['email' => 'bulk@example.com']);

    $this->actingAs($admin)->delete("/backoffice/users/{$single->id}");
    $this->delete('/backoffice/users', ['ids' => [$bulk->id]]);

    foreach (['single@example.com', 'bulk@example.com'] as $email) {
        Queue::assertPushed(RemoveFromMailingList::class, fn (RemoveFromMailingList $job) => $job->email === $email);
    }
});

it('does not queue contact removal when no segment is configured', function () {
    config(['services.resend.segment_id' => null]);
    Queue::fake();
    $user = User::factory()->create();

    app(DeleteUser::class)->handle($user);

    Queue::assertNotPushed(RemoveFromMailingList::class);
});

it('removes the contact when the removal job runs', function () {
    $this->mock(ResendSegment::class)->shouldReceive('remove')->once()->with('gone@example.com');

    (new RemoveFromMailingList('gone@example.com'))->handle(app(ResendSegment::class));
});
