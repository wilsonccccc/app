<?php

namespace App\Support;

/**
 * The Settings sheet is addressed by query string rather than by path: it rides
 * whatever page is open, so `?panel=settings&settings=<section>` is the whole
 * address. Server-side redirects need to speak that contract too — an OAuth
 * callback is a full browser round-trip, so the sheet it lands in has to be
 * reopened by the URL, not by React state that died three requests ago.
 *
 * Kept in one place so the parameter names cannot drift from
 * `resources/js/shared/lib/settings-panel-url.ts`, which reads the same URLs.
 */
class SettingsPanel
{
    /**
     * The page the sheet rides.
     *
     * `url()` used to take the page as an argument, guarding it against an open
     * redirect on the way in. No caller ever passed one — the two that have a
     * `redirect_to` to honour (OAuthController, AccountImportController) branch
     * on it themselves and only fall back here — so the parameter, the guard and
     * the query-merging it needed were all unreachable. A guard nothing reaches
     * reads like protection while providing none; the callers that need one
     * carry it where the untrusted value actually arrives.
     */
    private const PAGE = '/posts';

    /**
     * A deep link that opens one section of the Settings sheet.
     *
     * Callers append to what comes back — SubscriptionController adds
     * `&checkout=success` — so this always ends in a query the next `&` can
     * follow.
     */
    public static function url(string $section): string
    {
        return self::PAGE.'?panel=settings&settings='.rawurlencode($section);
    }

    /** The account roster, the surface every account-management redirect lands on. */
    public static function accounts(): string
    {
        return self::url('accounts');
    }
}
