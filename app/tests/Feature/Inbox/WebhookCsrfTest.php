<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

/*
 * The CSRF middleware skips itself entirely under runningUnitTests(), so a
 * plain feature POST cannot catch a missing exclusion. Disable only that test
 * bypass and exercise the public middleware handler with tokenless requests.
 */
beforeEach(function () {
    $this->csrf = new class(app(), app('encrypter')) extends ValidateCsrfToken
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    };
});

it('exempts comment webhook posts from csrf verification', function (string $social) {
    $request = Request::create("/webhooks/{$social}", 'POST');
    $request->setLaravelSession(app('session.store'));

    $response = $this->csrf->handle($request, fn () => response()->noContent());

    expect($response->getStatusCode())->toBe(204);
})->with(['threads', 'instagram', 'facebook']);

it('keeps space webhook management routes csrf protected', function () {
    $request = Request::create('/spaces/1/webhooks', 'POST');
    $request->setLaravelSession(app('session.store'));

    expect(fn () => $this->csrf->handle($request, fn () => response()->noContent()))
        ->toThrow(TokenMismatchException::class);
});
