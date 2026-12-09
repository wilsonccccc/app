<?php

namespace App\Models;

use App\Enums\CommentReplyStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommentReply extends Model
{
    /** @use HasFactory<\Database\Factories\CommentReplyFactory> */
    use HasFactory;

    protected $fillable = [
        'status',
        'inbox_comment_id',
        'account_id',
        'user_id',
        'content',
        'reply_to_remote_id',
        'published_at',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CommentReplyStatus::class,
            'published_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function inboxComment(): BelongsTo
    {
        return $this->belongsTo(InboxComment::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
