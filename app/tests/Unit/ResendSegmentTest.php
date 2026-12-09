<?php

use App\Models\User;
use App\Services\ResendSegment;

uses(Tests\TestCase::class);

/**
 * Bind a mock Resend client onto the container alias the facade resolves, so
 * the real client (which requires an API key) is never constructed.
 */
function fakeResendContacts(): Mockery\MockInterface
{
    $contacts = Mockery::mock();
    $client = Mockery::mock();
    $client->shouldReceive('contacts')->andReturn($contacts);
    app()->instance('resend', $client);

    return $contacts;
}

it('does not touch Resend when no segment is configured', function () {
    config(['services.resend.segment_id' => null]);

    $client = Mockery::spy();
    app()->instance('resend', $client);

    $user = new User(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    app(ResendSegment::class)->subscribe($user);

    $client->shouldNotHaveReceived('contacts');
});

it('adds the user as a contact in the configured segment', function () {
    config(['services.resend.segment_id' => 'seg_123']);

    fakeResendContacts()
        ->shouldReceive('create')
        ->once()
        ->with(Mockery::on(function (array $params) {
            return $params['segments'] === [['id' => 'seg_123']]
                && ! array_key_exists('audience_id', $params)
                && $params['email'] === 'ada@example.com'
                && $params['first_name'] === 'Ada'
                && $params['last_name'] === 'Lovelace'
                && $params['unsubscribed'] === false;
        }));

    $user = new User(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    app(ResendSegment::class)->subscribe($user);
});

it('sends a null last name for a single-word name', function () {
    config(['services.resend.segment_id' => 'seg_123']);

    fakeResendContacts()
        ->shouldReceive('create')
        ->once()
        ->with(Mockery::on(function (array $params) {
            return $params['first_name'] === 'Madonna' && $params['last_name'] === null;
        }));

    $user = new User(['name' => 'Madonna', 'email' => 'madonna@example.com']);

    app(ResendSegment::class)->subscribe($user);
});

it('removes a contact by email', function () {
    config(['services.resend.segment_id' => 'seg_123']);

    fakeResendContacts()->shouldReceive('remove')->once()->with('ada@example.com');

    app(ResendSegment::class)->remove('ada@example.com');
});

it('treats an already missing contact as removed', function () {
    config(['services.resend.segment_id' => 'seg_123']);

    fakeResendContacts()->shouldReceive('remove')->once()->andThrow(
        new Resend\Exceptions\ErrorException(['message' => 'Contact not found', 'name' => 'not_found', 'statusCode' => 404]),
    );

    app(ResendSegment::class)->remove('gone@example.com');
});

it('rethrows other Resend errors on remove so the job retries', function () {
    config(['services.resend.segment_id' => 'seg_123']);

    fakeResendContacts()->shouldReceive('remove')->once()->andThrow(
        new Resend\Exceptions\ErrorException(['message' => 'Too many requests', 'name' => 'rate_limit_exceeded', 'statusCode' => 429]),
    );

    app(ResendSegment::class)->remove('ada@example.com');
})->throws(Resend\Exceptions\ErrorException::class);

it('does not touch Resend on remove when no segment is configured', function () {
    config(['services.resend.segment_id' => null]);

    $client = Mockery::spy();
    app()->instance('resend', $client);

    app(ResendSegment::class)->remove('ada@example.com');

    $client->shouldNotHaveReceived('contacts');
});
