<?php

namespace App\Features;

use App\Models\User;

/**
 * Who gets the in-app assistant while it is being tried out.
 *
 * Off for everyone until `php artisan feature:assistant` turns it on for a
 * person, or `ASSISTANT_FOR_EVERYONE` opens it to all.
 */
class AssistantChat
{
    public string $name = 'assistant';

    /**
     * Pennant stores the first answer it gets for a person and never asks
     * again, so a setting read in resolve() would stop mattering to anyone who
     * had opened the app before it changed. This runs on every check instead,
     * which lets the setting open the assistant to everyone at once.
     */
    public function before(?User $user): ?bool
    {
        return config('ai.assistant.everyone') ? true : null;
    }

    public function resolve(?User $user): bool
    {
        return false;
    }
}
