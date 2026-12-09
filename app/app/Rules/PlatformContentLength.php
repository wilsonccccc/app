<?php

namespace App\Rules;

use App\Support\XCharacterCounter;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

class PlatformContentLength implements DataAwareRule, ValidationRule
{
    /** @var array<string, int> */
    private const LIMITS = [
        'threads' => 500,
        'x' => 280,
        'instagram' => 2200,
        'linkedin' => 3000,
        'tiktok' => 2200,
        'facebook' => 63206,
        'pinterest' => 500,
        'youtube' => 5000,
    ];

    /** @var array<string, mixed> */
    private array $data = [];

    /**
     * The network to judge against, when the payload does not carry one.
     *
     * Creating a post submits `items.*.social` beside the content, so the
     * network is read off the payload. Updating one submits a single flat post
     * whose network is the account it already belongs to — nothing in the body
     * names it — so UpdatePostRequest passes it in from the route instead.
     * Without that, the update path had no per-network limit at all: a 280-char
     * X post could be edited to 3000 and only refused by X hours later, as a
     * driver failure with no writer-facing cause.
     */
    public function __construct(private ?string $social = null, private bool $isPhoto = false) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $social = $this->social ?? $this->socialFromPayload($attribute);

        if (! is_string($social) || ! array_key_exists($social, self::LIMITS)) {
            return;
        }

        $isPhoto = $this->isPhoto;

        if (preg_match('/^items\.(\d+)\.main\./', $attribute, $matches)) {
            $isPhoto = data_get($this->data, "items.{$matches[1]}.main.media.0.type") === 'image';
        }

        if ($social === 'tiktok' && $isPhoto) {
            if (strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')) / 2 > 4000) {
                $fail('A TikTok photo caption cannot exceed 4000 characters (emoji may count as two).');
            }

            return;
        }

        $limit = self::LIMITS[$social];
        $length = $social === 'x' ? XCharacterCounter::count($value) : mb_strlen($value);

        if ($length > $limit) {
            $fail("Content for {$social} cannot exceed {$limit} characters.");
        }
    }

    /** The sibling `social` of whichever item this attribute belongs to. */
    private function socialFromPayload(string $attribute): ?string
    {
        if (! preg_match('/^items\.(\d+)\./', $attribute, $matches)) {
            return null;
        }

        $social = data_get($this->data, "items.{$matches[1]}.social");

        return is_string($social) ? $social : null;
    }
}
