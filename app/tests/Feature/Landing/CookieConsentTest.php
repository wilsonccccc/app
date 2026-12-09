<?php

use App\Support\CookieConsent;

it('provides consent-gated telemetry configuration and the marketing privacy policy', function () {
    config([
        'app.marketing_url' => 'https://marketing.example/',
        'telemetry' => [
            'posthog' => ['key' => 'phc_key', 'host' => 'https://ph.example'],
            'sentry_dsn' => 'https://key@sentry.example/1',
            'crisp_website_id' => 'crisp-id',
            'cookie_domain' => 'example',
        ],
    ]);

    $this->get('/signin')
        ->assertOk()
        ->assertSee('window.__ZILFU_TELEMETRY__', false)
        ->assertSee(Illuminate\Support\Js::from([
            'privacyUrl' => 'https://marketing.example/privacy',
            'disabled' => false,
            'clientPage' => false,
            'user' => null,
            'posthogKey' => 'phc_key',
            'posthogHost' => 'https://ph.example',
            'sentryDsn' => 'https://key@sentry.example/1',
            'crispWebsiteId' => 'crisp-id',
            'cookieDomain' => 'example',
        ])->toHtml(), false)
        ->assertDontSee('window.__ZILFU_CC__', false);
});

it('reads the consent contract shared with both browser applications', function () {
    $manifest = json_decode(file_get_contents(base_path('../packages/telemetry/consent.json')), true);

    expect(CookieConsent::name())->toBe($manifest['cookieName'])
        ->and(CookieConsent::version())->toBe($manifest['version']);
});
