<?php

use App\Enums\AccountCapability;
use App\Enums\ReplyKind;
use App\Jobs\ImportRecentPosts;
use App\Models\Account;
use App\Services\OAuth\AccountScopes;
use App\Services\Publishing\Drivers\InstagramPublishDriver;
use App\Support\ReplyTarget;
use Illuminate\Support\Facades\Http;

function permissionError(int $code = 10, ?int $subcode = null): array
{
    return ['error' => array_filter([
        'message' => 'Application does not have permission for this action',
        'code' => $code,
        'error_subcode' => $subcode,
    ], fn ($value): bool => $value !== null)];
}

it('records the refusal when instagram rejects a comment for want of the scope', function () {
    Http::fake(['graph.instagram.com/*' => Http::response(permissionError(), 400)]);

    $account = Account::factory()->instagram()->create();

    expect(fn () => (new InstagramPublishDriver)->publishReply(
        $account,
        ['content' => 'hi', 'media' => collect(), 'topic_tag' => null],
        new ReplyTarget('media-1', ReplyKind::Comment),
    ))->toThrow(Illuminate\Http\Client\RequestException::class);

    expect(app(AccountScopes::class)->lacks($account->fresh(), AccountCapability::FirstComment))
        ->toBeTrue();
});

it('leaves the account connected when a permission is missing', function () {
    Http::fake(['graph.instagram.com/*' => Http::response(permissionError(), 400)]);

    $account = Account::factory()->instagram()->create();

    try {
        (new InstagramPublishDriver)->publishReply(
            $account,
            ['content' => 'hi', 'media' => collect(), 'topic_tag' => null],
            new ReplyTarget('media-1', ReplyKind::Comment),
        );
    } catch (Throwable) {
        // The publish job handles the failure; this test is about the account.
    }

    // A missing permission is not a dead token: everything else still works,
    // and disconnecting would take publishing down over an optional feature.
    expect($account->fresh()->disconnected_at)->toBeNull();
});

it('does not record anything when the failure is unrelated to permissions', function () {
    Http::fake(['graph.instagram.com/*' => Http::response(['error' => ['message' => 'boom', 'code' => 2]], 500)]);

    $account = Account::factory()->instagram()->create();

    try {
        (new InstagramPublishDriver)->publishReply(
            $account,
            ['content' => 'hi', 'media' => collect(), 'topic_tag' => null],
            new ReplyTarget('media-1', ReplyKind::Comment),
        );
    } catch (Throwable) {
        //
    }

    expect($account->fresh()->scope_state)->toBeNull();
});

it('records a threads import refusal, the only way threads ever tells us', function () {
    Http::fake(['*/threads?*' => Http::response(permissionError(100, 33), 400)]);

    $account = Account::factory()->threads()->create();

    (new ImportRecentPosts($account))->handle(
        app(App\Services\Import\ImportManager::class),
        app(App\Services\OAuth\OAuthManager::class),
        app(App\Actions\ImportPost::class),
    );

    expect(app(AccountScopes::class)->lacks($account->fresh(), AccountCapability::Inbox))->toBeTrue()
        ->and($account->fresh()->disconnected_at)->toBeNull();
});
