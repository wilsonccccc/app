<?php

use App\Enums\ReplyKind;
use App\Enums\ReplyTargetType;
use App\Exceptions\UnsupportedReplyException;
use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use App\Services\Publishing\Drivers\FacebookPublishDriver;
use App\Services\Publishing\Drivers\InstagramPublishDriver;
use App\Services\Publishing\Drivers\LinkedInPublishDriver;
use App\Services\Publishing\Drivers\ThreadsPublishDriver;
use App\Services\Publishing\Drivers\XPublishDriver;
use App\Services\Publishing\PublishManager;
use App\Support\ReplyTarget;
use Illuminate\Support\Facades\Http;

it('reports a thread reply capability for threads', function () {
    expect((new ThreadsPublishDriver)->replyKind())->toBe(ReplyKind::Thread);
    expect(app(PublishManager::class)->supportsReply('threads'))->toBeTrue();
});

it('reports a comment reply capability for instagram', function () {
    expect((new InstagramPublishDriver)->replyKind())->toBe(ReplyKind::Comment);
    expect(app(PublishManager::class)->supportsReply('instagram'))->toBeTrue();
});

it('reports a comment reply capability for facebook', function () {
    expect((new FacebookPublishDriver)->replyKind())->toBe(ReplyKind::Comment);
    expect(app(PublishManager::class)->supportsReply('facebook'))->toBeTrue();
});

it('reports a comment reply capability for linkedin', function () {
    expect(app(LinkedInPublishDriver::class)->replyKind())->toBe(ReplyKind::Comment);
    expect(app(PublishManager::class)->supportsReply('linkedin'))->toBeTrue();
});

it('gates the pending reply capabilities to app-owner accounts', function () {
    $manager = app(PublishManager::class);

    expect($manager->supportsReplyFor(Account::factory()->threads()->create()))->toBeTrue()
        ->and($manager->supportsReplyFor(Account::factory()->instagram()->create()))->toBeTrue()
        ->and($manager->supportsReplyFor(Account::factory()->facebook()->create()))->toBeTrue()
        ->and($manager->supportsReplyFor(Account::factory()->linkedin()->create()))->toBeFalse();

    $ownerSpace = Space::factory()->for(User::factory()->appOwner())->create();

    expect($manager->supportsReplyFor(Account::factory()->for($ownerSpace)->linkedin()->create()))->toBeTrue()
        ->and($manager->supportsReplyFor(Account::factory()->for($ownerSpace)->x()->create()))->toBeFalse();
});

it('reports no reply capability for non-reply platforms', function () {
    expect((new XPublishDriver)->replyKind())->toBeNull();

    $manager = app(PublishManager::class);

    foreach (['x', 'tiktok', 'pinterest', 'youtube'] as $social) {
        expect($manager->supportsReply($social))->toBeFalse();
    }
});

it('publishes a threads reply against a parent remote id', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'reply-container']),
        'graph.threads.net/v1.0/reply-container*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'reply-1']),
        'graph.threads.net/v1.0/reply-1*' => Http::response(['permalink' => 'https://threads.net/t/reply']),
    ]);

    $account = Account::factory()->threads()->create();

    $result = (new ThreadsPublishDriver)->publishReply($account, [
        'content' => 'Grab the guide: https://example.com',
        'media' => collect(),
        'topic_tag' => null,
    ], new ReplyTarget('parent-remote-1', ReplyKind::Thread));

    expect($result['id'])->toBe('reply-1')
        ->and($result['permalink'])->toBe('https://threads.net/t/reply');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/threads')
        && ! str_contains($request->url(), '/threads_publish')
        && ($request->data()['reply_to_id'] ?? null) === 'parent-remote-1'
    );
});

it('publishes an instagram comment against the parent media id', function () {
    Http::fake([
        'graph.instagram.com/v22.0/media-1/comments' => Http::response(['id' => 'ig-comment-1']),
    ]);

    $account = Account::factory()->instagram()->create();

    $result = (new InstagramPublishDriver)->publishReply($account, [
        'content' => 'Get the guide: https://example.com',
        'media' => collect(),
        'topic_tag' => null,
    ], new ReplyTarget('media-1', ReplyKind::Comment));

    expect($result['id'])->toBe('ig-comment-1')
        ->and($result['permalink'])->toBeNull();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/media-1/comments')
        && ($request->data()['message'] ?? null) === 'Get the guide: https://example.com'
    );
});

it('publishes an instagram inbox reply against the parent comment id', function () {
    Http::fake([
        'graph.instagram.com/v22.0/ig-comment-9/replies' => Http::response(['id' => 'ig-reply-1']),
    ]);

    $account = Account::factory()->instagram()->create();

    $result = (new InstagramPublishDriver)->publishReply($account, [
        'content' => 'Thanks for the kind words!',
        'media' => collect(),
        'topic_tag' => null,
    ], new ReplyTarget('ig-comment-9', ReplyKind::Comment, targetType: ReplyTargetType::Comment));

    expect($result['id'])->toBe('ig-reply-1')
        ->and($result['permalink'])->toBeNull();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/ig-comment-9/replies')
        && ($request->data()['message'] ?? null) === 'Thanks for the kind words!'
    );
});

it('publishes a facebook comment against the parent post id', function () {
    Http::fake([
        'graph.facebook.com/v22.0/page-post-1/comments' => Http::response(['id' => 'fb-comment-1']),
        'graph.facebook.com/v22.0/fb-comment-1*' => Http::response(['permalink_url' => 'https://facebook.com/c/fb-comment-1']),
    ]);

    $account = Account::factory()->facebook()->create();

    $result = (new FacebookPublishDriver)->publishReply($account, [
        'content' => 'Get the guide: https://example.com',
        'media' => collect(),
        'topic_tag' => null,
    ], new ReplyTarget('page-post-1', ReplyKind::Comment));

    expect($result['id'])->toBe('fb-comment-1')
        ->and($result['permalink'])->toBe('https://facebook.com/c/fb-comment-1');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/page-post-1/comments')
        && ($request->data()['message'] ?? null) === 'Get the guide: https://example.com'
    );
});

it('publishes a facebook inbox reply against the parent comment id', function () {
    Http::fake([
        'graph.facebook.com/v22.0/fb-comment-9/comments' => Http::response(['id' => 'fb-reply-1']),
        'graph.facebook.com/v22.0/fb-reply-1*' => Http::response(['permalink_url' => 'https://facebook.com/c/fb-reply-1']),
    ]);

    $account = Account::factory()->facebook()->create();

    $result = (new FacebookPublishDriver)->publishReply($account, [
        'content' => 'Thanks for the kind words!',
        'media' => collect(),
        'topic_tag' => null,
    ], new ReplyTarget('fb-comment-9', ReplyKind::Comment, targetType: ReplyTargetType::Comment));

    expect($result['id'])->toBe('fb-reply-1')
        ->and($result['permalink'])->toBe('https://facebook.com/c/fb-reply-1');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/fb-comment-9/comments')
        && ($request->data()['message'] ?? null) === 'Thanks for the kind words!'
    );
});

it('publishes a linkedin comment against the parent post urn', function () {
    Http::fake([
        'api.linkedin.com/rest/socialActions/*/comments' => Http::response('', 201, [
            'x-restli-id' => 'urn:li:comment:(urn:li:activity:123,456)',
        ]),
    ]);

    $account = Account::factory()->linkedin()->create(['sid' => 'urn:li:person:abc']);

    $result = app(LinkedInPublishDriver::class)->publishReply($account, [
        'content' => 'More here: https://example.com',
        'media' => collect(),
        'topic_tag' => null,
    ], new ReplyTarget('urn:li:share:123', ReplyKind::Comment));

    expect($result['id'])->toBe('urn:li:comment:(urn:li:activity:123,456)')
        ->and($result['permalink'])->toBeNull();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/socialActions/')
        && str_contains($request->url(), '/comments')
        && ($request->data()['actor'] ?? null) === 'urn:li:person:abc'
        && ($request->data()['object'] ?? null) === 'urn:li:share:123'
        && ($request->data()['message']['text'] ?? null) === 'More here: https://example.com'
    );
});

it('throws when an unsupported driver is asked to reply', function () {
    $account = Account::factory()->x()->create();

    (new XPublishDriver)->publishReply($account, [
        'content' => 'nope',
        'media' => collect(),
        'topic_tag' => null,
    ], new ReplyTarget('parent', ReplyKind::Thread));
})->throws(UnsupportedReplyException::class);
