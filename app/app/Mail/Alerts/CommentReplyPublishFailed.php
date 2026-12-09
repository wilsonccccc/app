<?php

namespace App\Mail\Alerts;

use App\Models\CommentReply;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class CommentReplyPublishFailed extends Mailable
{
    public function __construct(public CommentReply $reply, public string $error) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Comment reply failed to publish',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.comment-reply-publish-failed',
            with: [
                'reply' => $this->reply,
                'error' => $this->error,
                'url' => route('inbox'),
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
