<?php

namespace App\Contracts;

use App\Enums\ReplyKind;
use App\Models\Account;
use App\Support\ReplyTarget;
use Illuminate\Database\Eloquent\Collection;

interface PublishDriver
{
    /**
     * Publish the post and report the id every later call will address it by.
     *
     * `id` is null when the platform accepted the post but cannot yet name it —
     * TikTok withholds a video id until moderation approves a public post, and
     * withholds it forever for a private one. Returning null keeps the caller
     * from storing something addressable-looking that no endpoint accepts;
     * anything the platform did hand back that a later repair can use belongs
     * in `metadata`, which is merged into the post's own.
     *
     * @param  array{content: string, media: Collection<int, \App\Models\Media>, topic_tag: ?string, metadata?: array<string, mixed>, checkpoint?: \Closure(array<string, mixed>): void}  $payload
     * @return array{id: ?string, permalink: ?string, metadata?: array<string, mixed>}
     */
    public function publish(Account $account, array $payload, ?string $replyToId = null): array;

    /**
     * How this platform lets you reply to one of your own published posts, or
     * null when it cannot. Threads/X chain a `Thread` reply; Instagram/Facebook/
     * LinkedIn post a `Comment` on the object; TikTok/Pinterest return null.
     *
     * Used to gate the scheduled follow-up comment feature in the UI, validation,
     * and the publish job before a reply is ever dispatched.
     */
    public function replyKind(): ?ReplyKind;

    /**
     * Publish a reply/comment that attaches to an already-published post.
     *
     * @param  array{content: string, media: Collection<int, \App\Models\Media>, topic_tag: ?string}  $payload
     * @return array{id: string, permalink: ?string}
     */
    public function publishReply(Account $account, array $payload, ReplyTarget $target): array;
}
