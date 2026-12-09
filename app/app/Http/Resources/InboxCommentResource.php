<?php

namespace App\Http\Resources;

use App\Models\CommentReply;
use App\Models\InboxComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class InboxCommentResource extends JsonResource
{
    /**
     * List rows render a one-line preview, never the thread. The turns still
     * have to be loaded to derive `last_message`, but shipping them would send
     * every conversation in the page to draw 20 previews — the open
     * conversation fetches its own turns via the `selected` prop.
     */
    private bool $withThread = true;

    public function withoutThread(): static
    {
        $this->withThread = false;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $turns = $this->whenLoaded('threadComments', fn () => $this->conversationTurns());

        return [
            'id' => $this->id,
            'status' => $this->status,
            'remote_comment_id' => $this->remote_comment_id,
            'remote_parent_id' => $this->remote_parent_id,
            'author_username' => $this->author_username,
            'author_name' => $this->author_name,
            'author_avatar' => $this->author_avatar,
            'content' => $this->content,
            'permalink' => $this->permalink,
            'is_verified' => (bool) ($this->metadata['is_verified'] ?? false),
            'remote_created_at' => $this->remote_created_at,
            'latest_activity_at' => $this->latest_activity_at ?? $this->remote_created_at,
            'account_id' => $this->account_id,
            'post_id' => $this->post_id,
            'account' => $this->whenLoaded('account', fn () => [
                'id' => $this->account->id,
                'social' => $this->account->social,
                'display_name' => $this->account->display_name,
                'handler' => $this->account->handler,
                'avatar' => $this->account->avatar,
            ]),
            'post' => $this->whenLoaded('post', fn () => $this->post ? [
                'id' => $this->post->id,
                // Fuller than the list preview: the conversation sheet has room.
                'preview' => Str::limit((string) $this->post->content, 500),
                // Stored by PublishPost on publish; absent for drafts/unpublished.
                'permalink' => $this->post->metadata['permalink'] ?? null,
                'media' => $this->postThumbnail(),
            ] : null),
            // The whole back-and-forth after the root's opening message, oldest-first.
            'thread' => $this->when(
                $this->withThread && $turns instanceof Collection,
                fn () => $turns->reject(fn ($turn) => $turn['key'] === 'c-'.$this->id)->values()
            ),
            // Newest turn, for the list-row preview.
            'last_message' => $this->when(
                $turns instanceof Collection,
                fn () => $this->lastMessage($turns)
            ),
        ];
    }

    /**
     * Flatten the conversation into ordered turns. Platform comments (both sides)
     * plus our in-app replies that have not yet been echoed back as an owned
     * comment — deduped by platform id so a reply never shows twice.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function conversationTurns(): Collection
    {
        $comments = $this->threadComments;
        $ownedRemoteIds = $comments->where('is_owned_by_me', true)->pluck('remote_comment_id')->all();

        $platform = $comments->map(fn (InboxComment $comment) => [
            'key' => 'c-'.$comment->id,
            'direction' => $comment->is_owned_by_me ? 'outgoing' : 'incoming',
            'source' => 'platform',
            'content' => $comment->content,
            'at' => $comment->remote_created_at,
            'permalink' => $comment->permalink,
            'author_username' => $comment->is_owned_by_me ? null : $comment->author_username,
            'author_name' => $comment->is_owned_by_me ? null : $comment->author_name,
            'author_avatar' => $comment->is_owned_by_me ? null : $comment->author_avatar,
            'status' => null,
            'error' => null,
            'reply_id' => null,
        ]);

        $inApp = $comments
            ->flatMap(fn (InboxComment $comment) => $comment->replies)
            ->reject(function (CommentReply $reply) use ($ownedRemoteIds) {
                $platformId = $reply->metadata['platform_id'] ?? null;

                return $platformId !== null && in_array($platformId, $ownedRemoteIds, true);
            })
            ->map(fn (CommentReply $reply) => [
                'key' => 'r-'.$reply->id,
                'direction' => 'outgoing',
                'source' => 'app',
                'content' => $reply->content,
                'at' => $reply->published_at ?? $reply->created_at,
                'permalink' => $reply->metadata['permalink'] ?? null,
                'author_username' => null,
                'author_name' => null,
                'author_avatar' => null,
                'status' => $reply->status,
                'error' => $reply->metadata['error'] ?? null,
                'reply_id' => $reply->id,
            ]);

        return $platform
            ->concat($inApp)
            ->sortBy(fn (array $turn) => $turn['at']?->getTimestamp() ?? 0)
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $turns
     * @return array<string, mixed>
     */
    private function lastMessage(Collection $turns): array
    {
        $last = $turns->last();

        return [
            'content' => Str::limit((string) ($last['content'] ?? ''), 120),
            'is_owned' => ($last['direction'] ?? 'incoming') === 'outgoing',
        ];
    }

    /**
     * The post's first media, for a thumbnail. Null unless media was eager
     * loaded — only the opened conversation loads it, never the list rows.
     *
     * @return array{url: string, type: string, alt: string|null}|null
     */
    private function postThumbnail(): ?array
    {
        if (! $this->post?->relationLoaded('media')) {
            return null;
        }

        $media = $this->post->media->sortBy('order')->first();

        return $media ? [
            'url' => $media->url,
            'type' => $media->type,
            'alt' => $media->alt,
        ] : null;
    }
}
