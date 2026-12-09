<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

/**
 * The API mount must stay stateless.
 *
 * Including the `web` group there starts a session and validates CSRF tokens.
 * Reads are exempt from CSRF, so this fails silently in one direction only:
 * every GET keeps working while every write answers 419 to a bearer-token
 * caller, which has no way to obtain a token.
 *
 * These assert middleware rather than round-tripping a request because
 * ValidateCsrfToken short-circuits on runningUnitTests(), so CSRF is invisible
 * to the test suite — a request-level test passes either way and would not have
 * caught the original regression.
 */
/**
 * The route's middleware with groups expanded to classes. `gatherMiddleware()`
 * alone returns group *names*, against which an assertion about a class inside
 * a group passes whether or not the group is applied.
 */
function apiRouteMiddleware(string $name): array
{
    $route = Route::getRoutes()->getByName($name);

    expect($route)->not->toBeNull("Route [{$name}] is not registered.");

    return [
        ...$route->gatherMiddleware(),
        ...app('router')->gatherRouteMiddleware($route),
    ];
}

it('does not apply the web group or CSRF validation to api write routes', function (string $name) {
    $middleware = apiRouteMiddleware($name);

    expect($middleware)->not->toContain('web')
        ->and($middleware)->not->toContain(ValidateCsrfToken::class);
})->with([
    'api.posts.store',
    'api.posts.update',
    'api.posts.destroy',
    'api.media.store',
    'api.media.sign',
    'api.slots.store',
    'api.spaces.store',
]);

it('still resolves route model bindings without the web group', function () {
    expect(apiRouteMiddleware('api.posts.store'))->toContain(SubstituteBindings::class);
});

it('keeps token authentication and throttling on the api mount', function () {
    $middleware = apiRouteMiddleware('api.posts.store');

    expect($middleware)->toContain('auth:sanctum')
        ->and($middleware)->toContain('throttle:api');
});

it('leaves the inertia mount of the same controllers stateful', function () {
    $middleware = apiRouteMiddleware('posts.store');

    expect($middleware)->toContain('web')
        ->and($middleware)->toContain('auth');
});
