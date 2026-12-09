<?php

namespace App\Enums;

enum WebhookEvent: string
{
    case PostPublished = 'post.published';
    case PostFailed = 'post.failed';
    case PostScheduled = 'post.scheduled';
    case CommentPublished = 'comment.published';
    case CommentFailed = 'comment.failed';
    case CommentReceived = 'comment.received';
    case AccountConnected = 'account.connected';
    case AccountDisconnected = 'account.disconnected';
}
