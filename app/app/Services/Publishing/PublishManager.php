<?php

namespace App\Services\Publishing;

use App\Contracts\PublishDriver;
use App\Services\Publishing\Drivers\FacebookPublishDriver;
use App\Services\Publishing\Drivers\InstagramPublishDriver;
use App\Services\Publishing\Drivers\LinkedInPublishDriver;
use App\Services\Publishing\Drivers\PinterestPublishDriver;
use App\Services\Publishing\Drivers\ThreadsPublishDriver;
use App\Services\Publishing\Drivers\TikTokPublishDriver;
use App\Services\Publishing\Drivers\XPublishDriver;
use App\Services\Publishing\Drivers\YouTubePublishDriver;

class PublishManager
{
    /** @var array<string, class-string<PublishDriver>> */
    protected array $drivers = [
        'threads' => ThreadsPublishDriver::class,
        'tiktok' => TikTokPublishDriver::class,
        'facebook' => FacebookPublishDriver::class,
        'instagram' => InstagramPublishDriver::class,
        'pinterest' => PinterestPublishDriver::class,
        'linkedin' => LinkedInPublishDriver::class,
        'x' => XPublishDriver::class,
        'youtube' => YouTubePublishDriver::class,
    ];

    public function driver(string $social): PublishDriver
    {
        if (! isset($this->drivers[$social])) {
            throw new \InvalidArgumentException("Unsupported publish driver: {$social}");
        }

        return app($this->drivers[$social]);
    }

    /**
     * Whether the platform can post a reply/comment to one of its own published
     * posts. Gates the scheduled follow-up comment feature in UI and validation.
     */
    public function supportsReply(string $social): bool
    {
        return isset($this->drivers[$social]) && $this->driver($social)->replyKind() !== null;
    }
}
