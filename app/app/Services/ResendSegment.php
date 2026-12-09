<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;
use Resend\Exceptions\ErrorException;
use Resend\Laravel\Facades\Resend;

/**
 * Adds users to the Resend mailing list (a Segment, formerly an Audience)
 * configured via `services.resend.segment_id`. When no segment is configured
 * the service is a no-op, so the Resend client is never resolved (which would
 * otherwise throw when no API key is set, e.g. in tests and local development).
 */
class ResendSegment
{
    /**
     * Create the user as a global Resend contact and add them to the configured
     * segment. Resend's global-contacts model no longer scopes the create call
     * by audience; the segment is attached via the `segments` payload instead.
     */
    public function subscribe(User $user): void
    {
        $segmentId = config('services.resend.segment_id');

        if (empty($segmentId)) {
            return;
        }

        Resend::contacts()->create([
            'email' => $user->email,
            'first_name' => $this->firstName($user),
            'last_name' => $this->lastName($user),
            'unsubscribed' => false,
            'segments' => [
                ['id' => $segmentId],
            ],
        ]);
    }

    /**
     * Delete the contact so a deleted user gets no more broadcasts or
     * automation emails. Global, like the prune command: Resend has no
     * "remove from segment". A contact that is already gone (or was never
     * created) counts as done.
     */
    public function remove(string $email): void
    {
        if (empty(config('services.resend.segment_id'))) {
            return;
        }

        try {
            Resend::contacts()->remove($email);
        } catch (ErrorException $e) {
            if ($e->getErrorCode() !== 404) {
                throw $e;
            }
        }
    }

    /**
     * Every contact in the configured segment, walked page by page.
     *
     * Pagination stops on a short page: a full one might still be the last, but
     * asking again for nothing costs a single request, whereas guessing wrong
     * silently truncates the list — and callers use this to decide what to
     * create or delete.
     *
     * @return array<int, array{id: string, email: string}>
     */
    public function contacts(): array
    {
        $segmentId = config('services.resend.segment_id');

        if (empty($segmentId)) {
            return [];
        }

        $contacts = [];
        $after = null;
        $limit = 100;

        do {
            $page = Resend::contacts()->list(array_filter([
                'segment_id' => $segmentId,
                'limit' => $limit,
                'after' => $after,
            ]));

            $rows = $page->data ?? [];

            foreach ($rows as $row) {
                $contacts[] = ['id' => $row->id, 'email' => $row->email];
            }

            $after = $rows === [] ? null : end($rows)->id;
        } while (count($rows) === $limit);

        return $contacts;
    }

    protected function firstName(User $user): ?string
    {
        return Str::of($user->name)->trim()->before(' ')->value() ?: null;
    }

    protected function lastName(User $user): ?string
    {
        $name = Str::of($user->name)->trim();

        if (! $name->contains(' ')) {
            return null;
        }

        return $name->after(' ')->trim()->value() ?: null;
    }
}
