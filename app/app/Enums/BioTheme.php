<?php

namespace App\Enums;

enum BioTheme: string
{
    case Minimal = 'minimal';
    case Bold = 'bold';
    case Neon = 'neon';
    case Soft = 'soft';
    case Classic = 'classic';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function description(): string
    {
        return match ($this) {
            self::Minimal => 'Clean & professional',
            self::Bold => 'Dark & modern',
            self::Neon => 'Cyberpunk glow',
            self::Soft => 'Warm & inviting',
            self::Classic => 'Editorial & timeless',
        };
    }

    /**
     * The appearance preset copied into a bio page's settings when this theme is selected.
     *
     * @return array{colors: array{bg: string, text: string, btn_bg: string, btn_text: string, btn_border: string|null}, btn_radius: string, font: string}
     */
    public function settings(): array
    {
        return match ($this) {
            self::Minimal => [
                'colors' => ['bg' => '#fafafa', 'text' => '#171717', 'btn_bg' => '#ffffff', 'btn_text' => '#171717', 'btn_border' => '#00000014'],
                'btn_radius' => 'rounded',
                'font' => 'inter',
            ],
            self::Bold => [
                'colors' => ['bg' => '#09090b', 'text' => '#fafafa', 'btn_bg' => '#ffffff14', 'btn_text' => '#fafafa', 'btn_border' => '#ffffff1a'],
                'btn_radius' => 'rounded',
                'font' => 'inter',
            ],
            self::Neon => [
                'colors' => ['bg' => '#050a08', 'text' => '#e0ffe8', 'btn_bg' => '#00000000', 'btn_text' => '#34d97e', 'btn_border' => '#34d97e4d'],
                'btn_radius' => 'pill',
                'font' => 'space-mono',
            ],
            self::Soft => [
                'colors' => ['bg' => '#faf7f4', 'text' => '#44352a', 'btn_bg' => '#f0ebe6', 'btn_text' => '#44352a', 'btn_border' => null],
                'btn_radius' => 'pill',
                'font' => 'quicksand',
            ],
            self::Classic => [
                'colors' => ['bg' => '#f8f7f4', 'text' => '#1c1c1c', 'btn_bg' => '#1c1c1c', 'btn_text' => '#f8f7f4', 'btn_border' => null],
                'btn_radius' => 'sharp',
                'font' => 'libre-baskerville',
            ],
        };
    }
}
