<?php

namespace App\Services\Publishing;

use App\Exceptions\PublishRefusedException;
use App\Models\Account;
use App\Services\Concerns\DetectsMetaTokenRevocation;
use Illuminate\Http\Client\RequestException;

class PublishRefusal
{
    use DetectsMetaTokenRevocation;

    /**
     * Statuses that mean the platform decided, not that it stumbled.
     *
     * Deliberately narrow. 401 and 403 are answers about who we are and what
     * we may do, and the next two attempts get the same answer three minutes
     * later — all retrying buys is three times the API spend and three Sentry
     * events for one failure. Everything else keeps its retries, including
     * 400: Meta hands one back for a container it has not finished
     * processing, which a later attempt very often does clear.
     */
    private const PERMANENT = [401, 403];

    /**
     * Meta's error subcode for an image outside Instagram's accepted aspect
     * ratio, sent under code 36003. The subcode rather than the code, because
     * it is the subcode that names this particular verdict.
     */
    private const META_ASPECT_RATIO = 2207009;

    /**
     * Reasons that share a status with a real refusal but describe a condition
     * the next attempt, minutes later, can clear on its own.
     *
     * Google answers rate limiting and its own outages with HTTP 403, the same
     * status it uses for a withdrawn permission, so the status alone cannot
     * tell them apart — and calling a throttle permanent would tell the user to
     * reconnect a perfectly healthy channel. Only Google nests a reason this
     * way, so the other platforms are unaffected.
     *
     * @var list<string>
     */
    private const TRANSIENT_REASONS = [
        'rateLimitExceeded',
        'userRateLimitExceeded',
        'backendError',
    ];

    /**
     * Reasons that mean the project's daily allowance is spent.
     *
     * Neither transient nor permanent, and kept apart from both for that
     * reason. The quota resets at midnight Pacific, so every one of the job's
     * remaining attempts — minutes apart — gets the identical 403; retrying
     * buys three Sentry events and a generic failure message for one verdict
     * that could not have changed. A YouTube upload costs about 1600 of the
     * project's 10,000 daily units, so this is an expected event rather than a
     * rare one, and it is worth saying plainly.
     *
     * @var list<string>
     */
    private const QUOTA_REASONS = [
        'quotaExceeded',
        'dailyLimitExceeded',
    ];

    /**
     * Read a failed publish request, and say whether it is worth trying again.
     *
     * Returns null when it is — the caller rethrows and the queue takes over.
     */
    public function from(RequestException $e, Account $account): ?PublishRefusedException
    {
        $status = $e->response->status();
        $problemType = $this->problemType($e);

        if ($account->social === 'x' && $problemType === 'usage-capped') {
            return new PublishRefusedException(
                message: $this->xForbiddenMessage("@{$account->handler}", $problemType),
                status: $status,
                responseBody: $e->response->body(),
                previous: $e,
            );
        }

        /**
         * Meta's aspect-ratio verdict, which the pre-publish shape check
         * normally reaches first — this is what is left when it cannot: an
         * image nobody could measure, or bounds Meta has moved since
         * `media.publish_image` was written. Permanent despite being a 400,
         * which the rule below would otherwise keep retrying: the next attempt
         * hands the very same file to the very same rule.
         */
        if ($this->metaSubcode($e) === self::META_ASPECT_RATIO) {
            return new PublishRefusedException(
                message: $this->aspectMessage($account),
                status: $status,
                responseBody: $e->response->body(),
                previous: $e,
            );
        }

        /**
         * Meta answers a token revoked out-of-band (password change,
         * deauthorization) with a 400, not a 401. No retry can refresh it.
         */
        if ($this->isTokenRevoked($e)) {
            return new PublishRefusedException(
                message: $this->message(401, $account, $problemType),
                status: $status,
                responseBody: $e->response->body(),
                previous: $e,
            );
        }

        if (! in_array($status, self::PERMANENT, true)) {
            return null;
        }

        // TikTok sets this 24-hour creator allowance per app during audit.
        // It is not a connection failure or a per-account post allowance.
        if ($account->social === 'tiktok' && $status === 403
            && $e->response->json('error.code') === 'reached_active_user_cap') {
            return new PublishRefusedException(
                message: "TikTok has reached its daily limit on the number of accounts that can publish through Zilfu, so this post for @{$account->handler} could not go out. Reconnecting will not help. Try scheduling the post again later, or publish it directly in TikTok.",
                status: $status,
                responseBody: $e->response->body(),
                previous: $e,
            );
        }

        $reason = $this->reason($e);

        if (in_array($reason, self::TRANSIENT_REASONS, true)) {
            return null;
        }

        return new PublishRefusedException(
            message: in_array($reason, self::QUOTA_REASONS, true)
                ? $this->quotaMessage($account)
                : $this->message($status, $account, $problemType),
            status: $status,
            responseBody: $e->response->body(),
            previous: $e,
        );
    }

    /**
     * A spent daily allowance, said as the thing the writer can act on:
     * schedule it again tomorrow. It is the app's quota rather than theirs, so
     * nothing here suggests reconnecting or upgrading — neither would help.
     */
    private function quotaMessage(Account $account): string
    {
        $platform = $this->platformName($account->social);

        return "{$platform} has reached its daily upload allowance for Zilfu, so this post could not go out. Nothing is wrong with @{$account->handler} — schedule the post again tomorrow.";
    }

    /**
     * Said as the thing the writer can act on, and with the bounds the shape
     * check itself reads, so the two cannot come to disagree about the numbers.
     */
    private function aspectMessage(Account $account): string
    {
        $platform = $this->platformName($account->social);
        $bounds = (array) config("media.publish_image.{$account->social}", []);

        if ($bounds === []) {
            return "{$platform} refused this post's image because of its aspect ratio. Crop it to a shape {$platform} accepts, then schedule the post again.";
        }

        return sprintf(
            "%s refused this post's image because of its aspect ratio: it takes between %s:1 and %s:1. Crop it and schedule the post again.",
            $platform,
            rtrim(rtrim(number_format((float) $bounds['min_aspect'], 2), '0'), '.'),
            rtrim(rtrim(number_format((float) $bounds['max_aspect'], 2), '0'), '.'),
        );
    }

    private function metaSubcode(RequestException $e): ?int
    {
        $subcode = $e->response->json('error.error_subcode');

        return is_int($subcode) ? $subcode : null;
    }

    /**
     * Say what happened in terms of the account, not the transport.
     *
     * The raw body this replaces ("HTTP request returned status code 403:
     * {"detail":"You are not permitted to perform this action."...}") was
     * rendered verbatim on the failed post, which told the person who wrote
     * it nothing they could act on.
     *
     * A 403 is deliberately hedged: the same status covers a permission the
     * account withdrew — which reconnecting fixes — and a limit the platform
     * has put on the app itself, which it does not. Promising that a
     * reconnect will fix it would be wrong half the time.
     */
    private function message(int $status, Account $account, ?string $problemType): string
    {
        $platform = $this->platformName($account->social);
        $handle = "@{$account->handler}";

        if ($account->social === 'x' && $status === 403) {
            return $this->xForbiddenMessage($handle, $problemType);
        }

        return match ($status) {
            401 => "{$platform} no longer accepts the connection for {$handle}. Reconnect the account, then schedule this post again.",
            default => "{$platform} refused to publish this post for {$handle}. Reconnect the account to refresh its permissions — if it still refuses, {$platform} has restricted what can be posted from here.",
        };
    }

    /**
     * X uses 403 after accepting the OAuth token, so reconnecting the same
     * account cannot change this verdict. Prefer the structured problem type
     * when X sends one; its common about:blank response leaves app access,
     * billing, account state and post policy indistinguishable.
     */
    private function xForbiddenMessage(string $handle, ?string $problemType): string
    {
        return match ($problemType) {
            'client-forbidden' => "X accepted the connection for {$handle}, but Zilfu's X app does not have access to publish posts. Reconnecting will not help — check the app's API access in the X Developer Console.",
            'usage-capped' => "X accepted the connection for {$handle}, but the X API usage cap has been reached. Reconnecting will not help — add API credits or raise the spending limit in the X Developer Console, then retry.",
            default => "X accepted the connection for {$handle}, but did not permit Zilfu to publish this post. Reconnecting again will not help — check the project's API credits and app access in the X Developer Console, then check whether X has restricted the account or this post.",
        };
    }

    /**
     * The platform's own name for what went wrong, from Google's standard
     * error envelope. Null for every platform that does not send one.
     */
    private function reason(RequestException $e): ?string
    {
        $body = $e->response->json();

        return is_array($body) ? ($body['error']['errors'][0]['reason'] ?? null) : null;
    }

    /**
     * X identifies actionable API failures with a problem URI. Keep only its
     * final segment so both api.x.com and docs.x.com variants classify alike.
     */
    private function problemType(RequestException $e): ?string
    {
        $body = $e->response->json();
        $type = is_array($body) ? ($body['type'] ?? null) : null;

        if (! is_string($type) || $type === '' || $type === 'about:blank') {
            return null;
        }

        $path = parse_url($type, PHP_URL_PATH);

        return is_string($path) ? basename($path) : null;
    }

    private function platformName(string $social): string
    {
        /** @var array<string, string> $names */
        $names = config('oauth.platform_names', []);

        return $names[$social] ?? ucfirst($social);
    }
}
