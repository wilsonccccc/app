<?php

namespace App\Jobs;

use App\Enums\ResendEvent;
use App\Jobs\Middleware\IdentifyUser;
use App\Models\User;
use App\Services\ResendEvents;
use App\Services\ResendSegment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Adds a newly signed-up user to the Resend mailing list, then reports the
 * signup so Resend can enrol the contact in the onboarding automations. Queued
 * so the signup request never blocks on Resend, and retried so a transient
 * Resend outage does not silently drop the contact. Only the user id travels in
 * the payload (the model is re-resolved on handle), so no PII is stored on the
 * queue.
 */
class SubscribeToMailingList implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var int[] */
    public array $backoff = [10, 60, 300];

    /**
     * `invited` marks a teammate who signed up through an organization
     * invitation. The onboarding automation branches on it: teammates join a
     * workspace that already has accounts, so the connect-your-first-account
     * nudges are not theirs to receive. It is captured at signup because the
     * invitation is consumed before this job runs.
     */
    public function __construct(public User $user, public bool $invited = false) {}

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [new IdentifyUser($this->user->id)];
    }

    /**
     * The event is sent from here rather than dispatched alongside this job so
     * the contact provably exists first: an event for an unknown address has
     * nothing to enrol, and two independent queue jobs give no ordering.
     */
    public function handle(ResendSegment $segment, ResendEvents $events): void
    {
        $segment->subscribe($this->user);

        // A string, not a bool: Resend's condition editor only compares against strings.
        $events->send($this->user, ResendEvent::UserCreated, [
            'joined_via' => $this->invited ? 'invitation' : 'direct',
        ]);
    }
}
