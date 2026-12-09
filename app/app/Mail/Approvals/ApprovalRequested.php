<?php

namespace App\Mail\Approvals;

use App\Models\PostReview;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ApprovalRequested extends Mailable implements ShouldQueue
{
    public function __construct(
        public PostReview $review,
        public User $approver,
        public int $postCount = 1,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->postCount > 1
                ? "{$this->postCount} posts are awaiting your approval"
                : 'A post is awaiting your approval',
        );
    }

    public function content(): Content
    {
        $requester = $this->review->requester;
        $preview = $this->review->post?->content;

        return new Content(
            markdown: 'mail.approval-requested',
            with: [
                'requesterName' => $requester?->name ?: $requester?->email,
                'postCount' => $this->postCount,
                'preview' => $preview,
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
