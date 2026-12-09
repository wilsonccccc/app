<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * Sanctum's token, plus the two columns that let one of them act as the
 * account's API key.
 *
 * Authentication is untouched: every request still matches the sha256 in
 * `token`. `secret` is a second, encrypted copy of the same string, written
 * only for the primary token, so Settings can reveal the key instead of
 * showing it once and losing it.
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    /**
     * How much of the key stays legible when it is masked: enough of the tail
     * to tell two keys apart, never enough to narrow a guess.
     */
    private const VISIBLE_TAIL = 5;

    protected $fillable = [
        'name',
        'token',
        'abilities',
        'expires_at',
        'is_primary',
        'secret',
    ];

    protected $hidden = [
        'token',
        'secret',
    ];

    /**
     * Merged with the parent's `$casts` property, not a replacement for it.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'secret' => 'encrypted',
        ];
    }

    /**
     * The key as the UI shows it before anyone asks to reveal it: the leading
     * `{id}|{prefix}` and the last few characters, dots for the rest.
     */
    public function maskedSecret(): ?string
    {
        if (! $this->secret) {
            return null;
        }

        $prefix = (string) config('sanctum.token_prefix', '');
        [$id, $rest] = array_pad(explode('|', $this->secret, 2), 2, '');

        /**
         * The prefix is read off the key rather than off config: it is baked in
         * at mint time and never revisited, so a key issued under an earlier
         * prefix must not be shown wearing the current one.
         */
        $head = $id.'|'.(str_starts_with($rest, $prefix) ? $prefix : '');
        $tail = substr($this->secret, -self::VISIBLE_TAIL);

        return $head.str_repeat('•', 24).$tail;
    }
}
