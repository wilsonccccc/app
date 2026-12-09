<?php

namespace App\Mail\Alerts;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

class PostFailureDigest extends Mailable
{
    public int $total;

    public Collection $groups;

    public function __construct(Collection $posts)
    {
        $this->total = $posts->count();
        $this->groups = $posts->groupBy(fn ($post) => json_encode([
            $post->account_id, $post->metadata['error'] ?? 'Unknown publishing error',
        ]))->map(function ($posts) {
            $post = $posts->first();

            return [
                'account' => $post->account->display_name ?: $post->account->handler,
                'platform' => ucfirst($post->account->social),
                'space' => $post->account->space->name,
                'error' => $post->metadata['error'] ?? 'Unknown publishing error',
                'count' => $posts->count(),
            ];
        })->sortByDesc('count')->values();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->total.' '.($this->total === 1 ? 'post needs' : 'posts need').' your attention',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.post-failure-digest',
            with: ['url' => route('posts', ['tab' => 'errors'])],
        );
    }
}
