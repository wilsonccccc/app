<?php

namespace App\Services\Comments\Drivers\Concerns;

trait VerifiesMetaWebhookSignature
{
    public function verifyWebhookSignature(string $rawBody, ?string $signature): bool
    {
        if ($signature === null || $signature === '') {
            return false;
        }

        $secret = $this->webhookSecret();

        if (! is_string($secret) || $secret === '') {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * The app secret Meta signs webhook payloads with (X-Hub-Signature-256).
     */
    abstract protected function webhookSecret(): mixed;
}
