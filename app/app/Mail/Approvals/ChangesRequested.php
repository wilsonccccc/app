<?php

namespace App\Mail\Approvals;

use App\Models\PostReview;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ChangesRequested extends Mailable implements ShouldQueue
{
    public function __construct(public PostReview $review, public ?string $comment = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Changes requested on your post',
        );
    }

    public function content(): Content
    {
        $preview = $this->review->post?->content;

        return new Content(
            markdown: 'mail.changes-requested',
            with: [
                'preview' => $preview,
                'comment' => $this->comment,
                'url' => route('approvals.show', $this->review),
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
