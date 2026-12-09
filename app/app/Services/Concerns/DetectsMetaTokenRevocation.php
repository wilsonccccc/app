<?php

namespace App\Services\Concerns;

use Illuminate\Http\Client\RequestException;

trait DetectsMetaTokenRevocation
{
    /**
     * Meta reports revoked tokens with code 190 and either OAuthException or
     * THApiException. Accept only 4xx responses: Threads can return a 5xx with
     * a revocation-shaped body even when the token remains valid.
     *
     * Threads also uses code 100 with the exact message "Authentication Error".
     * Code 100 alone is insufficient because Graph uses it for invalid fields
     * and deprecated metrics too.
     */
    protected function isTokenRevoked(\Throwable $e): bool
    {
        if (! $e instanceof RequestException || ! $e->response->clientError()) {
            return false;
        }

        $error = $e->response->json('error');

        if (! is_array($error) || ! in_array($error['type'] ?? null, ['OAuthException', 'THApiException'], true)) {
            return false;
        }

        $code = (int) ($error['code'] ?? 0);

        if ($code === 190) {
            return true;
        }

        return $code === 100
            && mb_strtolower(trim((string) ($error['message'] ?? ''))) === 'authentication error';
    }
}
