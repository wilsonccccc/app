<?php

namespace App\Services;

use App\Enums\ResendEvent;
use App\Models\User;
use Resend\Laravel\Facades\Resend;

/**
 * Fires named events at Resend to trigger Automations. Resend owns everything
 * downstream — the waiting, the branching, the template, and the unsubscribe
 * link — so the app only reports that something happened and never decides
 * whether an email is due.
 *
 * Gated on `services.resend.segment_id` for the same reason ResendSegment is:
 * without a configured mailing list no contact was ever created, so an event
 * has nobody to enrol, and the Resend client is never resolved (it throws when
 * no API key is set, e.g. in tests and local development).
 */
class ResendEvents
{
    /**
     * An empty payload is omitted rather than sent: PHP encodes `[]` as a JSON
     * array, and Resend rejects that with "expected record, received array".
     * Only the top level of the request body is object-cast by the SDK, so a
     * nested empty array reaches the API as-is.
     *
     * @param  array<string, mixed>  $payload
     */
    public function send(User $user, ResendEvent $event, array $payload = []): void
    {
        if (empty(config('services.resend.segment_id'))) {
            return;
        }

        Resend::events()->send(array_filter([
            'event' => $event->value,
            'email' => $user->email,
            'payload' => $payload === [] ? null : $payload,
        ]));
    }
}
