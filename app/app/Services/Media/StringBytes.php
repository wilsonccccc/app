<?php

namespace App\Services\Media;

/**
 * A {@see ByteSource} over bytes already in memory.
 */
class StringBytes implements ByteSource
{
    public function __construct(private string $bytes) {}

    public function read(int $offset, int $length): string
    {
        if ($length <= 0 || $offset < 0 || $offset >= strlen($this->bytes)) {
            return '';
        }

        return substr($this->bytes, $offset, $length);
    }

    public function size(): int
    {
        return strlen($this->bytes);
    }
}
