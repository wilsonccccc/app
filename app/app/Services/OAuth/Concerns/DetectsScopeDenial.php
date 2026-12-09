<?php

namespace App\Services\OAuth\Concerns;

use App\Enums\AccountCapability;
use App\Models\Account;
use App\Services\OAuth\AccountScopes;
use Illuminate\Http\Client\RequestException;

/**
 * Turns "the platform refused this call for want of a permission" into a
 * recorded fact on the account.
 *
 * This is the only way we ever learn the truth for Threads, which reports no
 * grants at connect and exposes no permissions endpoint — the refusal *is* the
 * signal. It is also the backstop everywhere else, because a scope granted
 * months ago can be revoked in the platform's own settings without telling us.
 *
 * Kept deliberately narrow, and separate from DetectsMetaTokenRevocation: a
 * missing permission and a dead token demand opposite responses. A dead token
 * disconnects the account; a missing permission must leave it connected,
 * because everything else about it still works and disconnecting would take
 * publishing down over an optional feature.
 */
trait DetectsScopeDenial
{
    /**
     * Meta answers a permission it never granted with code 10, and a field the
     * token cannot see with code 100 plus a subcode of 33. Neither is an
     * OAuthException — that type is reserved for authentication failures — so
     * matching on type would miss both.
     *
     * Code 100 alone is far too broad (Graph uses it for genuinely malformed
     * requests), hence the subcode. A 403 is included for platforms that answer
     * with the HTTP status rather than a Graph error body.
     */
    protected function isScopeDenied(\Throwable $e): bool
    {
        if (! $e instanceof RequestException) {
            return false;
        }

        if ($e->response->status() === 403) {
            return true;
        }

        $error = $e->response->json('error');

        if (! is_array($error)) {
            return false;
        }

        $code = (int) ($error['code'] ?? 0);

        if ($code === 10) {
            return true;
        }

        return $code === 100 && (int) ($error['error_subcode'] ?? 0) === 33;
    }

    /**
     * Record the refusal and let the original exception continue.
     *
     * Recording never swallows: the caller still fails, the comment still
     * errors, the import still logs. All this adds is that the next attempt
     * can be prevented instead of repeated.
     */
    protected function recordScopeDenial(Account $account, AccountCapability $capability, \Throwable $e): void
    {
        if (! $this->isScopeDenied($e)) {
            return;
        }

        app(AccountScopes::class)->recordCapabilityDenied($account, $capability);
    }
}
