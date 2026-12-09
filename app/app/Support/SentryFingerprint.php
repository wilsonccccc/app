<?php

namespace App\Support;

use Illuminate\Http\Client\RequestException;
use Sentry\Event;
use Sentry\EventHint;

/**
 * Redact credential query parameters before grouping Sentry events.
 *
 * Connection failures can include the full URL in exception messages, which
 * send_default_pii and breadcrumb filtering do not scrub. HTTP status and
 * provider error codes distinguish failures from the same driver location.
 */
class SentryFingerprint
{
    /**
     * Query parameters whose value is a credential.
     *
     * Matched only in `key=value` form, which is query-string syntax, so a
     * response body's `"code": 10` — the thing the fingerprint below is built
     * from — is left alone. `error_code=` is left alone too: an underscore is a
     * word character, so the boundary before `code` does not open inside it.
     */
    private const SECRET_PARAMS = [
        'access_token',
        'input_token',
        'fb_exchange_token',
        'refresh_token',
        'client_secret',
        'code',
    ];

    public static function beforeSend(Event $event, ?EventHint $hint): Event
    {
        self::redact($event);

        return self::fingerprint($event, $hint);
    }

    /**
     * Transactions skip before_send, yet carry the request URL — a connect
     * link's credential included — so they get the same redaction.
     */
    public static function beforeSendTransaction(Event $event, ?EventHint $hint): Event
    {
        self::redact($event);

        return $event;
    }

    /**
     * Strip credentials from everything on the event that carries a free-text
     * string we may have built from a URL.
     *
     * Breadcrumbs are deliberately not rewritten: they are immutable, the SDK
     * already filters the http one's query, and the remaining path into them is
     * a driver logging an exception message as log context — better fixed where
     * it is logged than reconstructed here.
     */
    private static function redact(Event $event): void
    {
        $exceptions = $event->getExceptions();

        foreach ($exceptions as $exception) {
            $exception->setValue(self::scrub($exception->getValue()));
        }

        $event->setExceptions($exceptions);

        /**
         * A client connect link, or the picker it leads to, carries its
         * credential in the path, so the request URL is scrubbed as well.
         */
        $request = $event->getRequest();

        if (isset($request['url']) && is_string($request['url'])) {
            $request['url'] = self::scrub($request['url']);
            $event->setRequest($request);
        }

        $message = $event->getMessage();

        if ($message === null) {
            return;
        }

        $formatted = $event->getMessageFormatted();

        $event->setMessage(
            self::scrub($message),
            array_map(fn ($param) => is_string($param) ? self::scrub($param) : $param, $event->getMessageParams()),
            $formatted === null ? null : self::scrub($formatted),
        );
    }

    /**
     * The value runs to the next separator, so the parameters around it survive
     * — a redacted message still shows which call failed and with what.
     */
    private static function scrub(string $value): string
    {
        $pattern = '/\b('.implode('|', self::SECRET_PARAMS).')=[^&\s"\'<>]*/i';
        $value = (string) preg_replace($pattern, '$1=[redacted]', $value);

        // Connect-link and client-picker tokens ride the path, not the query.
        return (string) preg_replace('#/(connect|oauth/import)/(?!done\b)[^/?\s"\'<>]+#', '/$1/[token]', $value);
    }

    private static function fingerprint(Event $event, ?EventHint $hint): Event
    {
        $exception = $hint?->exception;

        if (! $exception instanceof RequestException) {
            return $event;
        }

        $response = $exception->response;
        $parts = ['{{ default }}', 'http-'.$response->status()];

        $code = $response->json('error.code')      // Meta Graph, TikTok user endpoints
            ?? $response->json('code')             // LinkedIn string codes
            ?? $response->json('serviceErrorCode') // LinkedIn numeric codes
            ?? $response->json('error');           // TikTok/OAuth token endpoints

        if (is_scalar($code)) {
            $parts[] = (string) $code;
        }

        $event->setFingerprint($parts);

        return $event;
    }
}
