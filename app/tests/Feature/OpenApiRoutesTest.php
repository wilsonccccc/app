<?php

use Dedoc\Scramble\Scramble;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;

it('serves the OpenAPI document without redirecting it to the marketing site', function () {
    $this->getJson('/docs/api.json')
        ->assertOk()
        ->assertJsonPath('info.title', 'Zilfu')
        ->assertJsonPath('servers.0.url', rtrim((string) config('app.url'), '/').'/api');

    expect(public_path('openapi.json'))->toBeReadableFile();
});

it('uses the configured application URL in the generated API document', function () {
    $generator = app(Dedoc\Scramble\Generator::class);
    $spec = $generator(Scramble::getGeneratorConfig('default'));

    expect($spec['servers'][0]['url'])->toBe(rtrim((string) config('app.url'), '/').'/api');
});

it('only includes api-prefixed routes in the openapi spec', function () {
    $routeResolver = Scramble::getGeneratorConfig('default')->routes();

    $matchedRoutes = collect(RouteFacade::getRoutes()->getRoutes())
        ->filter(fn (Route $route) => $routeResolver($route));

    expect($matchedRoutes)->not->toBeEmpty();

    $matchedRoutes->each(function (Route $route) {
        expect($route->uri)->toStartWith('api/');
    });
});

it('only exposes the show method from the subscription controller', function () {
    $generator = app(Dedoc\Scramble\Generator::class);
    $spec = $generator(Scramble::getGeneratorConfig('default'));

    $subscriptionPaths = collect($spec['paths'])
        ->filter(fn ($ops, $path) => str_contains($path, 'subscription'));

    expect($subscriptionPaths)->toHaveCount(1)
        ->and($subscriptionPaths->keys()->first())->toBe('/subscription')
        ->and($subscriptionPaths->first())->toHaveKey('get');
});

/**
 * inertiaOr() returns `mixed`, so Scramble publishes an empty body for every
 * endpoint built on it unless InertiaOrReturnType is registered.
 */
it('describes the body of every successful response', function () {
    $generator = app(Dedoc\Scramble\Generator::class);
    $spec = $generator(Scramble::getGeneratorConfig('default'));

    $undescribed = [];

    foreach ($spec['paths'] as $path => $operations) {
        foreach ($operations as $method => $operation) {
            foreach ($operation['responses'] ?? [] as $status => $response) {
                $schema = $response['content']['application/json']['schema'] ?? null;

                if ((int) $status < 300 && (int) $status !== 204 && array_diff_key((array) $schema, ['type' => true]) === []) {
                    $undescribed[] = strtoupper($method)." {$path} {$status}";
                }
            }
        }
    }

    expect($undescribed)->toBe([])
        ->and($spec['paths']['/spaces/{space}/posts']['post']['responses'])->toHaveKey(201);
});
