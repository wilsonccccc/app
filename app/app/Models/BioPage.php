<?php

namespace App\Models;

use App\Enums\BioTheme;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class BioPage extends Model
{
    /** @use HasFactory<\Database\Factories\BioPageFactory> */
    use HasFactory;

    protected $fillable = [
        'slug',
        'title',
        'description',
        'avatar',
        'theme',
        'settings',
        'is_enabled',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'theme' => BioTheme::class,
            'settings' => 'array',
        ];
    }

    /**
     * Stored settings merged over the theme preset, so pages saved before
     * customization existed (or with partial settings) still resolve fully.
     *
     * @return array{colors: array{bg: string, text: string, btn_bg: string, btn_text: string, btn_border: string|null}, btn_radius: string, font: string}
     */
    public function effectiveSettings(): array
    {
        $defaults = $this->theme->settings();
        $settings = $this->settings ?? [];

        return [
            'colors' => array_merge($defaults['colors'], $settings['colors'] ?? []),
            'btn_radius' => $settings['btn_radius'] ?? $defaults['btn_radius'],
            'font' => $settings['font'] ?? $defaults['font'],
        ];
    }

    /** @return array<string, string> */
    public function cssVariables(): array
    {
        $settings = $this->effectiveSettings();
        $colors = $settings['colors'];
        $font = config('bio.fonts')[$settings['font']] ?? config('bio.fonts.inter');

        $variables = [
            '--bio-bg' => $colors['bg'],
            '--bio-text' => $colors['text'],
            '--bio-btn-bg' => $colors['btn_bg'],
            '--bio-btn-text' => $colors['btn_text'],
            '--bio-btn-radius' => match ($settings['btn_radius']) {
                'sharp' => '0.25rem',
                'pill' => '9999px',
                default => '0.75rem',
            },
            '--bio-btn-border' => $colors['btn_border'] ? "1px solid {$colors['btn_border']}" : 'none',
            '--bio-font' => $font['family'],
        ];

        return $variables;
    }

    /** @return Attribute<string|null, never> */
    protected function avatarUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->avatar ? Storage::disk('s3')->url($this->avatar) : null,
        );
    }

    /** @return Attribute<string, never> */
    protected function publicUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => rtrim(config('bio.url'), '/').'/u/'.$this->slug,
        );
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(BioBlock::class)->orderBy('sort_order');
    }
}
