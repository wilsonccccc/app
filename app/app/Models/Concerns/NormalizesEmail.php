<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

trait NormalizesEmail
{
    /** Normalize ordinary model writes before the database enforces the invariant. */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): mixed => is_string($value) ? Str::lower($value) : $value,
        );
    }
}
