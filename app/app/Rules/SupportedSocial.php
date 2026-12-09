<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SupportedSocial implements ValidationRule
{
    /**
     * Every social a post may target. Has no owner awareness by design — the
     * gate that protects a social still in rollout is the connect gate
     * (OAuthManager::connectableBy), so nobody can hold an account row for one
     * without passing it. Leaving a connectable social out here would let the
     * owner connect a channel and then be unable to post to it.
     *
     * @var list<string>
     */
    private const SUPPORTED = [
        'threads',
        'x',
        'instagram',
        'linkedin',
        'tiktok',
        'facebook',
        'pinterest',
        'youtube',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        if (! in_array($value, self::SUPPORTED, true)) {
            $fail('Unsupported social platform.');
        }
    }
}
