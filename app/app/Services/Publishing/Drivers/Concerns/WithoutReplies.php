<?php

namespace App\Services\Publishing\Drivers\Concerns;

use App\Enums\ReplyKind;
use App\Exceptions\UnsupportedReplyException;
use App\Models\Account;
use App\Support\ReplyTarget;

/**
 * Default reply behavior for drivers that cannot post a reply or comment to one
 * of their own published posts. Capability is null and any attempt fails loudly
 * rather than silently dropping the target.
 */
trait WithoutReplies
{
    public function replyKind(): ?ReplyKind
    {
        return null;
    }

    /**
     * @param  array{content: string, media: \Illuminate\Support\Collection, topic_tag: ?string}  $payload
     * @return array{id: string, permalink: ?string}
     */
    public function publishReply(Account $account, array $payload, ReplyTarget $target): array
    {
        throw new UnsupportedReplyException(static::class);
    }
}
