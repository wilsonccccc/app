<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

class TikTokPhotoTitle implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(private ?string $social = null, private bool $isPhoto = false) {}

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $social = $this->social;
        $isPhoto = $this->isPhoto;

        if (preg_match('/^items\.(\d+)\./', $attribute, $matches)) {
            $social = data_get($this->data, "items.{$matches[1]}.social");
            $isPhoto = data_get($this->data, "items.{$matches[1]}.main.media.0.type") === 'image';
        }

        if ($social === 'tiktok' && $isPhoto && is_string($value)
            && strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')) / 2 > 90) {
            $fail('A TikTok photo title cannot exceed 90 characters (emoji may count as two).');
        }
    }
}
