<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PendingPostFailure extends Model
{
    protected $fillable = ['post_id', 'user_id', 'version'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public static function record(Post $post): void
    {
        // A new version keeps failures arriving during delivery in the next digest.
        static::query()->upsert([
            'post_id' => $post->id,
            'user_id' => $post->user_id,
            'version' => (string) Str::uuid(),
        ], ['post_id'], ['user_id', 'version', 'updated_at']);
    }
}
