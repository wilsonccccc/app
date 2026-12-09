<?php

namespace App\Mail\Alerts;

use App\Models\ScheduledComment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class CommentPublishFailed extends Mailable
{
    public function __construct(public ScheduledComment $comment, public string $error) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Follow-up comment failed to publish',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.comment-publish-failed',
            with: [
                'comment' => $this->comment,
                'error' => $this->error,
                'url' => route('posts.index', $this->comment->account->space),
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
