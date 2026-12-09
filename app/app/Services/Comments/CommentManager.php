<?php

namespace App\Services\Comments;

use App\Contracts\CommentDriver;
use App\Services\Comments\Drivers\FacebookCommentDriver;
use App\Services\Comments\Drivers\InstagramCommentDriver;
use App\Services\Comments\Drivers\ThreadsCommentDriver;

class CommentManager
{
    /** @var array<string, class-string<CommentDriver>> */
    protected array $drivers = [
        'threads' => ThreadsCommentDriver::class,
        'instagram' => InstagramCommentDriver::class,
        'facebook' => FacebookCommentDriver::class,
    ];

    public function driver(string $social): CommentDriver
    {
        if (! isset($this->drivers[$social])) {
            throw new \InvalidArgumentException("Unsupported comment driver: {$social}");
        }

        return app($this->drivers[$social]);
    }

    /**
     * Whether the platform can surface comments into the inbox. Gates the
     * Inbox feature in the UI, the inbox query, and reconciliation.
     */
    public function supportsComments(string $social): bool
    {
        return isset($this->drivers[$social]) && $this->driver($social)->commentIngestion() !== null;
    }

    /**
     * The socials that can surface comments — used to scope reconciliation and
     * the inbox query.
     *
     * @return list<string>
     */
    public function supported(): array
    {
        return array_values(array_filter(
            array_keys($this->drivers),
            fn (string $social) => $this->supportsComments($social),
        ));
    }
}
