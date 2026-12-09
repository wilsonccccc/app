<?php

namespace App\Mail\Approvals;

use App\Models\PostReview;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PostApproved extends Mailable implements ShouldQueue
{
    public function __construct(public PostReview $review) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your post was approved',
        );
    }

    public function content(): Content
    {
        $preview = $this->review->post?->content;

        return new Content(
            markdown: 'mail.post-approved',
            with: [
                'preview' => $preview,
                'publishNow' => $this->review->publish_now,
                'scheduledAt' => $this->review->scheduled_at,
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
