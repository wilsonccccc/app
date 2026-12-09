<?php

namespace App\Support;

use App\Enums\ReplyKind;
use App\Enums\ReplyTargetType;

/**
 * Describes the published post a reply/comment should attach to, plus how the
 * driver should attach it. Drivers translate ($remoteId, $kind) into their own
 * API surface (a thread reply or an object comment). $targetType says what
 * $remoteId points at — platforms like Instagram use different endpoints for
 * commenting on media (/{media-id}/comments) versus replying to a comment
 * (/{comment-id}/replies), while Threads accepts either id the same way.
 */
class ReplyTarget
{
    public function __construct(
        public string $remoteId,
        public ReplyKind $kind,
        public ?string $rootRemoteId = null,
        public ReplyTargetType $targetType = ReplyTargetType::Media,
    ) {}
}
