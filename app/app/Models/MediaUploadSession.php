<?php

namespace App\Models;

use App\Enums\MediaUploadSessionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaUploadSession extends Model
{
    /** @use HasFactory<\Database\Factories\MediaUploadSessionFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id',
        'status',
        'items',
        'expires_at',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'items' => 'array',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'status' => MediaUploadSessionStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isPending(): bool
    {
        return $this->status === MediaUploadSessionStatus::Pending && ! $this->isExpired();
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', MediaUploadSessionStatus::Pending->value)
            ->where('expires_at', '>', now());
    }
}
