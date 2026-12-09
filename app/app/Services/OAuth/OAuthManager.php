<?php

namespace App\Services\OAuth;

use App\Contracts\DeclaresRefreshWindow;
use App\Contracts\OAuthDriver;
use App\Exceptions\OAuthRefreshException;
use App\Models\Account;
use App\Models\User;
use App\Services\OAuth\Drivers\FacebookDriver;
use App\Services\OAuth\Drivers\InstagramDriver;
use App\Services\OAuth\Drivers\LinkedInDriver;
use App\Services\OAuth\Drivers\PinterestDriver;
use App\Services\OAuth\Drivers\ThreadsDriver;
use App\Services\OAuth\Drivers\TikTokDriver;
use App\Services\OAuth\Drivers\XDriver;
use App\Services\OAuth\Drivers\YouTubeDriver;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class OAuthManager
{
    /** @var list<string> */
    private const RECONNECT_ONLY_SOCIALS = ['x'];

    /**
     * The default renewal margin. Suits a token measured in days or months;
     * a driver whose token is shorter-lived than this declares its own via
     * DeclaresRefreshWindow.
     */
    private const DEFAULT_REFRESH_WINDOW = 3600;

    /**
     * Renewal margins already resolved, so a repeated expiry check does not
     * rebuild the same driver to read the same constant.
     *
     * @var array<string, int>
     */
    private array $refreshWindows = [];

    /** @var array<string, class-string<OAuthDriver>> */
    protected array $drivers = [
        'threads' => ThreadsDriver::class,
        'tiktok' => TikTokDriver::class,
        'facebook' => FacebookDriver::class,
        'instagram' => InstagramDriver::class,
        'pinterest' => PinterestDriver::class,
        'linkedin' => LinkedInDriver::class,
        'x' => XDriver::class,
        'youtube' => YouTubeDriver::class,
    ];

    public function driver(string $social): OAuthDriver
    {
        if (! isset($this->drivers[$social])) {
            throw new \InvalidArgumentException("Unsupported OAuth social: {$social}");
        }

        return app($this->drivers[$social]);
    }

    /**
     * Every social with a registered driver, regardless of rollout state.
     *
     * Deliberately not narrowed to the connect-enabled list: the `in:` rule on
     * /oauth/redirect, RefreshOAuthTokens' whereIn and the backoffice all
     * read this to mean "a driver exists". Narrowing it
     * would stop refreshing tokens for socials that no longer accept new
     * connections, including existing X accounts.
     *
     * @return string[]
     */
    public function supported(): array
    {
        return array_keys($this->drivers);
    }

    /**
     * Drivers offered for new connections, including owner-only rollouts.
     * Reconnect-only socials retain their drivers without appearing here.
     *
     * @return string[]
     */
    public function connectSupported(): array
    {
        return array_values(array_diff($this->supported(), self::RECONNECT_ONLY_SOCIALS));
    }

    public function reconnectOnly(string $social): bool
    {
        return in_array($social, self::RECONNECT_ONLY_SOCIALS, true);
    }

    /**
     * The socials any user may connect. A registered driver absent from this
     * list is owner-only unless it is reconnect-only.
     *
     * Fails closed: a missing or malformed `oauth.connect_enabled` yields an
     * empty list, not every driver. This is an authorization decision, so the
     * safe failure is a connect flow that visibly stops working rather than
     * one that silently opens a social still under platform review.
     *
     * @return string[]
     */
    public function connectEnabled(): array
    {
        $enabled = config('oauth.connect_enabled');

        return is_array($enabled)
            ? array_values(array_intersect($this->connectSupported(), $enabled))
            : [];
    }

    /**
     * Whether this user may start a connect for this social. App owners bypass
     * the rollout list, since the owner holds the developer/tester grants while
     * the platform's own review is pending — the same carve-out
     * ImportManager::enabledFor and PublishManager::supportsReplyFor make.
     */
    public function connectableBy(?User $user, string $social): bool
    {
        return in_array($social, $this->connectSupported(), true)
            && (in_array($social, $this->connectEnabled(), true) || (bool) $user?->isAppOwner());
    }

    public function reconnectableBy(?User $user, string $social): bool
    {
        return isset($this->drivers[$social])
            && ($this->reconnectOnly($social) || $this->connectableBy($user, $social));
    }

    /**
     * Refresh the account's access token in place when it is expired or
     * about to expire within the hour. Marks the account disconnected when
     * the refresh permanently fails (e.g. the refresh token was revoked).
     *
     * Refreshes are serialized per account behind a lock: providers such as
     * X rotate the refresh token on every use, so two concurrent refreshes
     * would spend the same refresh token and the loser would be wrongly
     * disconnected.
     */
    public function ensureFreshToken(Account $account): void
    {
        if (! $this->needsRefresh(json_decode($account->session, true), $account->social)) {
            return;
        }

        Cache::lock("oauth-refresh:{$account->id}", 60)->block(15, function () use ($account) {
            $account->refresh();

            $session = json_decode($account->session, true);

            if (! $this->needsRefresh($session, $account->social)) {
                return;
            }

            try {
                $tokens = $this->driver($account->social)->refresh($session);
            } catch (OAuthRefreshException $e) {
                if ($e->requiresReconnect) {
                    $account->update(['disconnected_at' => now()]);
                }

                throw $e;
            }

            $account->update([
                'session' => json_encode(array_filter([
                    'access_token' => $tokens['access_token'],
                    'expires_at' => now()->addSeconds($tokens['expires_in'])->toIso8601String(),
                    'refresh_token' => $tokens['refresh_token'] ?? $session['refresh_token'] ?? null,
                ])),
            ]);

            $account->refresh();
        });
    }

    /**
     * Whether the stored token is close enough to expiry to renew.
     *
     * The margin is an hour for platforms whose tokens last days, and whatever
     * a DeclaresRefreshWindow driver asks for otherwise — Google's YouTube
     * token lives 3599 seconds, one second inside the default, so the default
     * would renew it on literally every use.
     *
     * @param  array<string, mixed>|null  $session
     */
    private function needsRefresh(?array $session, ?string $social = null): bool
    {
        if (! isset($session['access_token'], $session['expires_at'])) {
            return false;
        }

        return ! Carbon::parse($session['expires_at'])
            ->isAfter(now()->addSeconds($this->refreshWindowSeconds($social)));
    }

    /**
     * The renewal margin for a social, in seconds.
     *
     * Answered off the class-string wherever it can be: this runs twice per
     * ensureFreshToken call — once before the lock and once inside it — on
     * every publish, comment, analytics, import and scope-sync job, and
     * resolving a driver out of the container to read a constant is pure
     * overhead. Only a driver that declares a window is ever built, and only
     * once per social.
     */
    private function refreshWindowSeconds(?string $social): int
    {
        if ($social === null || ! isset($this->drivers[$social])) {
            return self::DEFAULT_REFRESH_WINDOW;
        }

        if (! is_a($this->drivers[$social], DeclaresRefreshWindow::class, true)) {
            return self::DEFAULT_REFRESH_WINDOW;
        }

        if (isset($this->refreshWindows[$social])) {
            return $this->refreshWindows[$social];
        }

        /** @var DeclaresRefreshWindow $driver */
        $driver = $this->driver($social);

        return $this->refreshWindows[$social] = $driver->refreshWindowSeconds();
    }
}
