<?php

namespace App\Mail\Approvals;

use App\Models\PostReview;
use App\Models\ReviewComment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class NewReviewComment extends Mailable implements ShouldQueue
{
    public function __construct(public PostReview $review, public ReviewComment $comment) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New comment on a post review',
        );
    }

    public function content(): Content
    {
        $author = $this->comment->author?->name
            ?? $this->comment->author?->email
            ?? $this->comment->reviewClient?->label
            ?? 'Someone';

        return new Content(
            markdown: 'mail.new-review-comment',
            with: [
                'authorName' => $author,
                'body' => $this->comment->body,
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
