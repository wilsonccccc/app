<?php

namespace App\Services\Analytics\Metrics;

/**
 * How a platform's total interaction count is arrived at.
 *
 * Some platforms hand back a total of their own (Instagram's
 * total_interactions), which is authoritative and must be preferred — summing
 * the components instead would silently disagree with the native app. The rest
 * are summed from named components, and naming them is what stops a rate from
 * being quoted without saying what went into it.
 */
class InteractionsDefinition
{
    /**
     * @param  list<string>  $components
     * @param  list<string>  $fallbackKeys
     */
    private function __construct(
        public readonly string $label,
        public readonly string $definition,
        public readonly ?string $nativeKey,
        public readonly array $components,
        public readonly array $fallbackKeys = [],
    ) {}

    /**
     * The platform reports its own interaction total under one key.
     *
     * A native total needs a declared fallback because the two things it can
     * mean on disk are not the same: the platform said zero, or the platform
     * said nothing. Instagram omits total_interactions for some media types
     * while returning likes, comments, saves and shares in the same response,
     * and scoring that post as nothing sinks it to the bottom of top posts and
     * drags the engagement rate down while its own Likes card reads non-zero.
     * The native figure stays authoritative wherever it exists — the fallback
     * is only consulted for a blob that does not carry it.
     *
     * @param  list<string>  $fallbackKeys
     */
    public static function native(string $key, string $label, string $definition, array $fallbackKeys = []): self
    {
        return new self($label, $definition, $key, [$key], $fallbackKeys);
    }

    /**
     * No native total; sum these component keys.
     *
     * @param  list<string>  $keys
     */
    public static function components(array $keys, string $label, string $definition): self
    {
        return new self($label, $definition, null, $keys);
    }

    public function isNative(): bool
    {
        return $this->nativeKey !== null;
    }

    /**
     * How the score is arrived at by declaration, which is not the same
     * question as how a given range's score was actually arrived at: a native
     * platform that omitted its total for every post in the range was summed
     * from the parts, and saying "native" there names a key those posts do not
     * carry. Anything describing a range asks the report, which knows the blobs
     * it added up; this answers for a range that scored nothing at all.
     */
    public function source(): string
    {
        return $this->isNative() ? 'native' : 'summed';
    }
}
