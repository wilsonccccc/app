<?php

use App\Models\User;
use Illuminate\Support\Facades\Queue;

/**
 * @param  array<int, array{id: string, email: string}>  $contacts
 */
function fakeResendSegmentContacts(array $contacts): Mockery\MockInterface
{
    $service = Mockery::mock();
    $service->shouldReceive('list')->andReturn((object) [
        'data' => array_map(fn (array $row) => (object) $row, $contacts),
    ]);

    $client = Mockery::mock();
    $client->shouldReceive('contacts')->andReturn($service);
    app()->instance('resend', $client);

    return $service;
}

beforeEach(function () {
    config(['services.resend.segment_id' => 'seg_123']);

    // A configured segment makes User::created subscribe to the mailing list,
    // which is not what these tests exercise -- and would reach the real client.
    Queue::fake();
});

it('refuses to run outside production without force', function () {
    $client = Mockery::spy();
    app()->instance('resend', $client);

    $this->artisan('resend:prune-contacts')->assertFailed();

    $client->shouldNotHaveReceived('contacts');
});

it('refuses to run when this database has no users', function () {
    $client = Mockery::spy();
    app()->instance('resend', $client);

    $this->artisan('resend:prune-contacts --force --delete')->assertFailed();

    $client->shouldNotHaveReceived('contacts');
});

it('reports without deleting on a dry run', function () {
    User::factory()->create(['email' => 'real@zilfu.app']);

    $service = fakeResendSegmentContacts([
        ['id' => 'c_1', 'email' => 'real@zilfu.app'],
        ['id' => 'c_2', 'email' => 'test@example.test'],
    ]);

    $service->shouldNotReceive('remove');

    $this->artisan('resend:prune-contacts --force')
        ->expectsOutputToContain('test@example.test')
        ->assertSuccessful();
});

it('deletes only the contacts with no matching user', function () {
    User::factory()->create(['email' => 'real@zilfu.app']);

    $service = fakeResendSegmentContacts([
        ['id' => 'c_1', 'email' => 'real@zilfu.app'],
        ['id' => 'c_2', 'email' => 'test@example.test'],
    ]);

    $service->shouldReceive('remove')->once()->with('c_2');

    $this->artisan('resend:prune-contacts --force --delete')->assertSuccessful();
});

it('matches emails regardless of case', function () {
    User::factory()->create(['email' => 'Ada@Zilfu.app']);

    $service = fakeResendSegmentContacts([
        ['id' => 'c_1', 'email' => 'ada@zilfu.app'],
    ]);

    $service->shouldNotReceive('remove');

    $this->artisan('resend:prune-contacts --force --delete')
        ->expectsOutputToContain('Nothing to prune')
        ->assertSuccessful();
});
