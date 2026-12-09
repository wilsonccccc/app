<?php

namespace App\Enums;

enum InboundWebhookEventKind: string
{
    /** A signature-verified webhook delivery. */
    case Received = 'received';

    /** A POST whose X-Hub-Signature-256 did not match (rejected with 403). */
    case InvalidSignature = 'invalid_signature';

    /** A hub.challenge subscription handshake attempt. */
    case Verification = 'verification';

    /** The reconciliation poll created comments the webhook never delivered. */
    case SyncCaught = 'sync_caught';
}
