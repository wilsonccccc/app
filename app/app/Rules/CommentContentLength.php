<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Comment bodies have their own per-platform ceilings, distinct from the post
 * ceilings in PlatformContentLength — a Facebook post allows 63206 characters
 * but a Facebook comment only 8000.
 */
class CommentContentLength implements DataAwareRule, ValidationRule
{
    /** @var array<string, int> */
    public const LIMITS = [
        'threads' => 500,
        'instagram' => 2200,
        'facebook' => 8000,
        'linkedin' => 1250,
    ];

    /** Threads, the first platform to ship the capability, has the tightest limit. */
    public const FALLBACK = 500;

    /** @var array<string, mixed> */
    private array $data = [];

    /**
     * @param  int|null  $limit  Pass the resolved limit when the target account is
     *                           already known; leave null to derive it from the
     *                           `items` the composer is posting to.
     */
    public function __construct(private ?int $limit = null) {}

    public static function for(?string $social): int
    {
        return self::LIMITS[$social] ?? self::FALLBACK;
    }

    /**
     * The strictest limit across a set of socials. The composer sends one
     * follow-up body that fans out to every selected account, so it has to fit
     * the tightest of them. Socials with no comment capability are ignored:
     * PostCreator never attaches a ScheduledComment to those posts.
     *
     * @param  array<int, mixed>  $socials
     */
    public static function across(array $socials): int
    {
        $limits = array_values(array_intersect_key(
            self::LIMITS,
            array_flip(array_filter($socials, is_string(...))),
        ));

        return $limits === [] ? self::FALLBACK : min($limits);
    }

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

        $limit = $this->limit
            ?? self::across(array_column((array) data_get($this->data, 'items', []), 'social'));

        if (mb_strlen($value) > $limit) {
            $fail("A follow-up comment cannot exceed {$limit} characters.");
        }
    }
}
