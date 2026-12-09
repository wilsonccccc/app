<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewComment extends Model
{
    /** @use HasFactory<\Database\Factories\ReviewCommentFactory> */
    use HasFactory;

    protected $fillable = [
        'post_review_id',
        'user_id',
        'body',
    ];

    public function review(): BelongsTo
    {
        return $this->belongsTo(PostReview::class, 'post_review_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
