<?php

namespace App\Services\Media;

/**
 * Random access over an object's bytes.
 *
 * Probing an upload only ever needs a few kilobytes of header, so the probes
 * address bytes by offset rather than streaming: a seek past a 400MB `mdat`
 * costs nothing, where reading through it costs the whole object.
 */
interface ByteSource
{
    /**
     * Read up to $length bytes from $offset, returning fewer at end of file.
     */
    public function read(int $offset, int $length): string;

    public function size(): int;
}
