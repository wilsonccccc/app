<?php

namespace App\Support;

final class CookieConsent
{
    /** The browser and server read the same versioned consent contract. */
    private static function manifest(): array
    {
        static $manifest;

        return $manifest ??= json_decode(
            file_get_contents(dirname(__DIR__, 3).'/packages/telemetry/consent.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    public static function name(): string
    {
        return self::manifest()['cookieName'];
    }

    public static function version(): int
    {
        return self::manifest()['version'];
    }
}
