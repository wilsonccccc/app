<?php

namespace App\Mail\Workspace;

use App\Models\OrganizationInvitation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrganizationInvitationMail extends Mailable implements ShouldQueue
{
    public string $rawToken;

    public function __construct(public OrganizationInvitation $invitation, ?string $rawToken = null)
    {
        $rawToken ??= $invitation->raw_token;

        if ($rawToken === null) {
            throw new \LogicException('OrganizationInvitationMail requires the raw token; the hashed DB column cannot be used to build the URL.');
        }

        $this->rawToken = $rawToken;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'You have been invited to join '.$this->invitation->organization->name.' on '.config('app.name'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.organization-invitation',
            with: [
                'invitation' => $this->invitation,
                'organization' => $this->invitation->organization,
                'inviter' => $this->invitation->inviter,
                'acceptUrl' => route('invitations.show', $this->rawToken),
                'expiresAt' => $this->invitation->expires_at,
                'spaceCount' => $this->invitation->organization->spaces()->count(),
            ],
        );
    }

    /**
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
