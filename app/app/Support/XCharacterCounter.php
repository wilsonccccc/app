<?php

namespace App\Support;

final class XCharacterCounter
{
    public const LIMIT = 280;

    /** @var list<array{0: int, 1: int}> */
    private const SINGLE_WEIGHT_RANGES = [
        [0, 4351],
        [8192, 8205],
        [8208, 8223],
        [8242, 8247],
    ];

    /**
     * X gives emoji and code points outside its four light ranges a weight of
     * two. An entire emoji grapheme still weighs two, including variation
     * selectors, skin tones, flags and zero-width-joiner sequences.
     */
    public static function count(string $value): int
    {
        preg_match_all('/\X/u', $value, $matches);

        return array_sum(array_map(self::graphemeWeight(...), $matches[0] ?? []));
    }

    private static function graphemeWeight(string $grapheme): int
    {
        if (preg_match('/[\p{Extended_Pictographic}\p{Regional_Indicator}\x{20E3}]/u', $grapheme) === 1) {
            return 2;
        }

        return array_sum(array_map(self::codePointWeight(...), mb_str_split($grapheme)));
    }

    private static function codePointWeight(string $character): int
    {
        $codePoint = mb_ord($character);

        foreach (self::SINGLE_WEIGHT_RANGES as [$start, $end]) {
            if ($codePoint >= $start && $codePoint <= $end) {
                return 1;
            }
        }

        return 2;
    }
}
