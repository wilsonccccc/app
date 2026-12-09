<?php

namespace App\Models;

use App\Enums\BioBlockType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BioBlock extends Model
{
    /** @use HasFactory<\Database\Factories\BioBlockFactory> */
    use HasFactory;

    protected $fillable = [
        'type',
        'content',
        'sort_order',
        'is_visible',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => BioBlockType::class,
            'content' => 'array',
            'is_visible' => 'boolean',
        ];
    }

    public function bioPage(): BelongsTo
    {
        return $this->belongsTo(BioPage::class);
    }
}
