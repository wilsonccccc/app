<?php

/** Evaluates config/telemetry.php as a server with only these variables would. */
function telemetryConfigWith(array $variables): array
{
    $names = ['POSTHOG_KEY', 'POSTHOG_HOST', 'SENTRY_BROWSER_DSN', 'CRISP_WEBSITE_ID', 'TELEMETRY_COOKIE_DOMAIN'];
    $before = array_intersect_key($_SERVER, array_flip($names));

    try {
        foreach ($names as $name) {
            unset($_SERVER[$name], $_ENV[$name]);
        }

        $_SERVER = [...$_SERVER, ...$variables];

        return require config_path('telemetry.php');
    } finally {
        $_SERVER = [...array_diff_key($_SERVER, array_flip($names)), ...$before];
    }
}

it('reports nowhere unless the server sets keys', function (array $variables) {
    $config = telemetryConfigWith($variables);

    expect($config['posthog']['key'])->toBeEmpty()
        ->and($config['sentry_dsn'])->toBeEmpty()
        ->and($config['crisp_website_id'])->toBeEmpty()
        ->and($config['cookie_domain'])->toBeEmpty()
        ->and(json_encode($config))->not->toContain('zilfu');
})->with([
    'unset' => [[]],
    'left blank, as in .env.example' => [[
        'POSTHOG_KEY' => '', 'POSTHOG_HOST' => '', 'SENTRY_BROWSER_DSN' => '', 'CRISP_WEBSITE_ID' => '', 'TELEMETRY_COOKIE_DOMAIN' => '',
    ]],
]);

it('reads the keys from the environment', function () {
    expect(telemetryConfigWith([
        'POSTHOG_KEY' => 'phc_key',
        'POSTHOG_HOST' => 'https://ph.example',
        'SENTRY_BROWSER_DSN' => 'https://key@sentry.example/1',
        'CRISP_WEBSITE_ID' => 'crisp-id',
        'TELEMETRY_COOKIE_DOMAIN' => 'example.com',
    ]))->toBe([
        'posthog' => ['key' => 'phc_key', 'host' => 'https://ph.example'],
        'sentry_dsn' => 'https://key@sentry.example/1',
        'crisp_website_id' => 'crisp-id',
        'cookie_domain' => 'example.com',
    ]);
});
