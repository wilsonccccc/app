<?php

use App\Models\Account;
use App\Services\Publishing\PublishRefusal;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

function refusalFor(int $status, string $body = '{}'): RequestException
{
    return new RequestException(new Response(new Psr7Response($status, [], $body)));
}

beforeEach(function () {
    $this->account = Account::factory()->x()->create(['handler' => 'zilfu']);
    $this->refusal = app(PublishRefusal::class);
});

it('refuses a 403 with a message naming the platform and the account', function () {
    $refused = $this->refusal->from(
        refusalFor(403, '{"detail":"You are not permitted to perform this action.","status":403}'),
        $this->account,
    );

    expect($refused)->not->toBeNull()
        ->and($refused->status)->toBe(403)
        ->and($refused->getMessage())->toContain('X accepted the connection for @zilfu')
        ->and($refused->getMessage())->toContain('Reconnecting again will not help')
        ->and($refused->getMessage())->not->toContain('HTTP request returned status code');
});

it('explains when the x app lacks endpoint access', function () {
    $refused = $this->refusal->from(
        refusalFor(403, '{"type":"https://api.x.com/2/problems/client-forbidden","title":"Forbidden"}'),
        $this->account,
    );

    expect($refused)->not->toBeNull()
        ->and($refused->getMessage())->toContain("Zilfu's X app does not have access")
        ->and($refused->getMessage())->toContain('X Developer Console');
});

it('explains when x api usage is capped', function () {
    $refused = $this->refusal->from(
        refusalFor(429, '{"type":"https://api.x.com/2/problems/usage-capped","title":"Usage cap exceeded"}'),
        $this->account,
    );

    expect($refused)->not->toBeNull()
        ->and($refused->getMessage())->toContain('API usage cap has been reached')
        ->and($refused->getMessage())->toContain('add API credits');
});

it('keeps the raw body on the refusal without putting it in the message', function () {
    $body = '{"detail":"You are not permitted to perform this action.","status":403}';

    $refused = $this->refusal->from(refusalFor(403, $body), $this->account);

    expect($refused->responseBody)->toBe($body)
        ->and($refused->getMessage())->not->toContain('detail');
});

it('explains the tiktok app creator cap and preserves the provider response', function () {
    $account = Account::factory()->tiktok()->create(['handler' => 'atlas']);
    $body = '{"error":{"code":"reached_active_user_cap","message":"reached_active_user_cap","log_id":"test-log-id"}}';
    $exception = refusalFor(403, $body);

    $refused = $this->refusal->from($exception, $account);

    expect($refused)->not->toBeNull()
        ->and($refused->status)->toBe(403)
        ->and($refused->getMessage())->toContain('daily limit on the number of accounts', '@atlas', 'Reconnecting will not help', 'Try scheduling the post again later', 'publish it directly in TikTok')
        ->and($refused->getMessage())->not->toContain('reached_active_user_cap', 'test-log-id')
        ->and($refused->responseBody)->toBe($body)
        ->and($refused->getPrevious())->toBe($exception);
});

it('keeps other tiktok refusals distinct from the app creator cap', function (int $status, string $body, string $message) {
    $account = Account::factory()->tiktok()->create(['handler' => 'atlas']);

    expect($this->refusal->from(refusalFor($status, $body), $account)->getMessage())
        ->toContain($message)
        ->not->toContain('daily limit on the number of accounts');
})->with([
    'expired connection' => [401, '{"error":{"code":"access_token_invalid"}}', 'no longer accepts the connection'],
    'other refusal' => [403, '{"error":{"code":"scope_not_authorized"}}', 'refused to publish'],
    'non-json refusal' => [403, 'Forbidden', 'refused to publish'],
]);

it('does not apply the tiktok creator cap message to other platforms', function () {
    expect($this->refusal->from(
        refusalFor(403, '{"error":{"code":"reached_active_user_cap"}}'),
        $this->account,
    )->getMessage())->not->toContain('daily limit on the number of accounts');
});

it('tells the owner to reconnect on a 401', function () {
    $refused = $this->refusal->from(refusalFor(401), $this->account);

    expect($refused)->not->toBeNull()
        ->and($refused->status)->toBe(401)
        ->and($refused->getMessage())->toContain('X no longer accepts the connection for @zilfu')
        ->and($refused->getMessage())->toContain('Reconnect');
});

it('names whichever platform the account belongs to', function () {
    $account = Account::factory()->threads()->create(['handler' => 'atlas']);

    expect($this->refusal->from(refusalFor(403), $account)->getMessage())
        ->toContain('Threads refused to publish this post for @atlas');
});

/**
 * Only identity and permission are decided answers. Everything else keeps the
 * retries it has always had — a 400 from Meta routinely means a container it
 * has not finished processing, which a later attempt clears.
 */
it('leaves retryable statuses to the queue', function (int $status) {
    expect($this->refusal->from(refusalFor($status), $this->account))->toBeNull();
})->with([400, 404, 408, 429, 500, 502, 503]);

function googleRefusal(string $reason): RequestException
{
    return refusalFor(403, (string) json_encode(['error' => [
        'code' => 403,
        'errors' => [['domain' => 'youtube.quota', 'reason' => $reason]],
    ]]));
}

/**
 * Google answers a throttle with the same 403 it uses for a withdrawn
 * permission. Reading only the status told the user to reconnect a channel that
 * is working perfectly, so the reason in the body decides — and a throttle does
 * clear inside the job's own retry budget.
 */
it('leaves a google throttle to the queue', function (string $reason) {
    expect($this->refusal->from(googleRefusal($reason), $this->account))->toBeNull();
})->with(['rateLimitExceeded', 'userRateLimitExceeded', 'backendError']);

/**
 * A spent daily quota is the one Google reason that is neither. It resets at
 * midnight Pacific, so all three attempts get the identical 403 minutes apart —
 * three Sentry events and three API calls for a verdict that could not have
 * changed. It fails once instead, and says the thing the writer can act on.
 */
it('fails a spent daily quota once instead of retrying into a wall', function (string $reason) {
    $refused = $this->refusal->from(googleRefusal($reason), $this->account);

    expect($refused)->not->toBeNull()
        ->and($refused->status)->toBe(403)
        ->and($refused->getMessage())->toContain('daily upload allowance')
        ->and($refused->getMessage())->toContain('schedule the post again tomorrow');
})->with(['quotaExceeded', 'dailyLimitExceeded']);

/** Nothing is wrong with the connection, so nothing here suggests reconnecting. */
it('does not tell the owner to reconnect over a quota they did not spend', function () {
    expect($this->refusal->from(googleRefusal('quotaExceeded'), $this->account)->getMessage())
        ->not->toContain('Reconnect')
        ->and($this->refusal->from(googleRefusal('quotaExceeded'), $this->account)->getMessage())
        ->not->toContain('refused to publish');
});

it('still refuses a google 403 that names a permission problem', function () {
    $body = json_encode(['error' => [
        'code' => 403,
        'errors' => [['domain' => 'youtube.header', 'reason' => 'insufficientPermissions']],
    ]]);

    $refused = $this->refusal->from(refusalFor(403, $body), $this->account);

    expect($refused)->not->toBeNull()
        ->and($refused->status)->toBe(403);
});

it('still refuses a bare 403 that carries no json body at all', function () {
    expect($this->refusal->from(refusalFor(403, 'Forbidden'), $this->account))->not->toBeNull();
});

it('refuses a meta aspect ratio verdict without retrying it', function () {
    $account = Account::factory()->instagram()->create(['handler' => 'atlas']);
    $body = '{"error":{"message":"The aspect ratio is not supported.","type":"OAuthException","code":36003,"error_subcode":2207009}}';

    $refused = $this->refusal->from(refusalFor(400, $body), $account);

    expect($refused)->not->toBeNull()
        ->and($refused->status)->toBe(400)
        ->and($refused->getMessage())->toContain('Instagram refused this post\'s image')
        ->and($refused->getMessage())->toContain('between 0.8:1 and 1.91:1')
        ->and($refused->getMessage())->not->toContain('HTTP request returned status code')
        ->and($refused->responseBody)->toBe($body);
});

it('refuses a meta 400 for a revoked token and asks for a reconnect', function () {
    $account = Account::factory()->instagram()->create(['handler' => 'atlas']);

    $refused = $this->refusal->from(
        refusalFor(400, '{"error":{"message":"Error validating access token","type":"OAuthException","code":190,"error_subcode":460}}'),
        $account,
    );

    expect($refused)->not->toBeNull()
        ->and($refused->status)->toBe(400)
        ->and($refused->getMessage())->toBe('Instagram no longer accepts the connection for @atlas. Reconnect the account, then schedule this post again.');
});

/** Every other 400 keeps its retries: a container Meta is still processing clears. */
it('keeps retrying a meta 400 that is not about the shape', function () {
    $account = Account::factory()->instagram()->create();

    expect($this->refusal->from(
        refusalFor(400, '{"error":{"message":"Media ID is not available","code":9007,"error_subcode":2207027}}'),
        $account,
    ))->toBeNull();
});
