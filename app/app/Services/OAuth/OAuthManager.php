<?php

namespace App\Services\OAuth;

use App\Contracts\DeclaresRefreshWindow;
use App\Contracts\OAuthDriver;
use App\Exceptions\OAuthRefreshException;
use App\Models\Account;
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
    /**
     * The services.{social} key holding the app's public id, where it is not
     * `client_id`. TikTok calls it a client key, on the wire and in config.
     *
     * @var array<string, string>
     */
    private const CLIENT_ID_KEYS = [
        'tiktok' => 'client_key',
    ];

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
     * Every social with a registered driver, whether or not it is enabled.
     *
     * Deliberately not narrowed to enabled(): the `in:` rule on
     * /oauth/redirect and the backoffice read this to mean "a driver exists".
     *
     * @return string[]
     */
    public function supported(): array
    {
        return array_keys($this->drivers);
    }

    /**
     * The socials this server has an OAuth app configured for, in driver
     * order (see isEnabled).
     *
     * Having the keys is what turns a platform on: it is offered on every
     * connect grid and connect link, accepts connects and reconnects, and is
     * polled for analytics. Leaving a platform's client id, secret or redirect
     * URI unset in the environment switches all of that off. The frontend reads the same
     * list off the `connect_socials` page prop.
     *
     * @return string[]
     */
    public function enabled(): array
    {
        return array_values(array_filter($this->supported(), $this->isEnabled(...)));
    }

    /**
     * Whether this social has a driver and its OAuth app fully configured:
     * client id, client secret and redirect URI. Fails closed: an empty string
     * counts as unset, so a blank `X_CLIENT_ID=` or `X_REDIRECT_URI=` line in
     * the environment disables X rather than offering a connect the provider
     * will refuse.
     */
    public function isEnabled(string $social): bool
    {
        if (! isset($this->drivers[$social])) {
            return false;
        }

        $idKey = self::CLIENT_ID_KEYS[$social] ?? 'client_id';

        return filled(config("services.{$social}.{$idKey}"))
            && filled(config("services.{$social}.client_secret"))
            && filled(config("services.{$social}.redirect_uri"));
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
     *
     * A disabled social has no app credentials to refresh with, so it is never
     * sent to the provider. A token inside its renewal margin still works, so
     * it is used as is; one that has actually expired is refused without
     * requiresReconnect. Sending blank credentials could be answered as a dead
     * grant and disconnect the account, so switching a platform off would cost
     * every customer a reconnect once its keys came back.
     */
    public function ensureFreshToken(Account $account): void
    {
        $session = json_decode($account->session, true);

        if (! $this->needsRefresh($session, $account->social)) {
            return;
        }

        if (! $this->isEnabled($account->social)) {
            if (Carbon::parse($session['expires_at'])->isFuture()) {
                return;
            }

            $platform = config("oauth.platform_names.{$account->social}", $account->social);

            throw new OAuthRefreshException("{$platform} is not available right now, so this account's connection could not be renewed.");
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
