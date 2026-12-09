<?php

namespace App\Services\Publishing;

use App\Contracts\PublishDriver;
use App\Models\Account;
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

    /**
     * Whether the reply capability is available for this specific account. A
     * driver may declare a ReplyKind while its social is still off the
     * config('publishing.reply_enabled') rollout list — app-owner accounts
     * bypass the list, mirroring the OAuth scope grant: the owner holds
     * unapproved permissions as a tester during App Review.
     */
    public function supportsReplyFor(Account $account): bool
    {
        return $this->supportsReply($account->social)
            && (in_array($account->social, config('publishing.reply_enabled', []), true)
                || (bool) $account->space?->user?->isAppOwner());
    }
}
