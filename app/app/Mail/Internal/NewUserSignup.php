<?php

namespace App\Mail\Internal;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class NewUserSignup extends Mailable implements ShouldQueue
{
    public function __construct(
        public User $user,
        public string $method,
        public ?string $invitedToOrganization = null,
        public ?string $invitedBy = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->invitedToOrganization !== null
                ? 'A new user joined from an invitation!'
                : 'A new user just signed up!',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.new-user-signup',
            with: [
                'user' => $this->user,
                'method' => $this->method,
                'invitedToOrganization' => $this->invitedToOrganization,
                'invitedBy' => $this->invitedBy,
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
