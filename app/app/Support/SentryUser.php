<?php

namespace App\Support;

use Sentry\State\Scope;

use function Sentry\configureScope;

/**
 * Names who an error happened to.
 *
 * The account id and nothing else. It turns "0 users affected" into a real
 * blast radius — one unlucky account against every account on the platform is
 * the first question any of these issues raises — and it resolves to a person
 * against our own database whenever one has to be contacted, so the email would
 * only duplicate it somewhere we would then have to guard. `send_default_pii`
 * stays off, so nothing else about the request rides along, and the frontend
 * sets the same single field (see shared/lib/sentry-identity.ts).
 */
class SentryUser
{
    public static function identify(?int $userId): void
    {
        if ($userId === null) {
            return;
        }

        configureScope(function (Scope $scope) use ($userId): void {
            $scope->setUser(['id' => (string) $userId]);
        });
    }
}
