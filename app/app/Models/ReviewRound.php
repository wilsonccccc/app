<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewRound extends Model
{
    /** @use HasFactory<\Database\Factories\ReviewRoundFactory> */
    use HasFactory;

    protected $fillable = [
        'post_review_id',
        'requested_by_user_id',
        'requested_at',
        'decided_by_user_id',
        'decision',
        'decided_at',
        'publish_now',
        'scheduled_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'publish_now' => 'boolean',
        ];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(PostReview::class, 'post_review_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }
}
