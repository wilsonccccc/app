<?php

namespace App\Actions;

use App\Enums\WebhookEvent;
use App\Jobs\SubscribeFacebookWebhooks;
use App\Models\Account;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use App\Services\AvatarUploader;
use App\Services\OAuth\AccountScopes;
use App\Services\OAuth\ConnectContext;
use App\Services\WebhookDispatcher;
use Illuminate\Http\Request;

/**
 * Imports the selected OAuth pages into a space as accounts and, for a
 * member's own login, soft-disconnects same-social accounts absent from the
 * returned pages. Shared by the manual selection flow and the single-page
 * auto-import.
 */
class ImportOAuthPages
{
    public function __construct(
        private AvatarUploader $avatarUploader,
        private WebhookDispatcher $dispatcher,
        private CaptureProductEvent $events,
        private MetricHealthRecorder $health,
        private AccountScopes $scopes,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $pages
     * @param  array<int, string>  $selectedSids
     * @return list<Account> the accounts written
     */
    public function handle(Request $request, ConnectContext $context, string $social, array $pages, array $selectedSids): array
    {
        $space = $context->space;

        $pages = collect($pages);
        $pageIds = $pages->pluck('id')->all();
        $selected = array_values(array_intersect($selectedSids, $pageIds));

        $unavailable = Account::sidsConnectedElsewhere($pageIds, $social, $space->id);
        $selected = array_values(array_diff($selected, $unavailable));

        $hadAccounts = $space->user->accounts()->exists();
        $imported = [];

        foreach ($pages as $page) {
            if (! in_array($page['id'], $selected, true)) {
                continue;
            }

            $avatar = $this->avatarUploader->upload($page['picture'] ?? null);

            $account = $space->accounts()->updateOrCreate(
                [
                    'sid' => $page['id'],
                    'social' => $social,
                ],
                [
                    'display_name' => $page['name'],
                    'handler' => $page['name'],
                    'avatar' => $avatar,
                    'session' => json_encode(array_filter([
                        'access_token' => $page['access_token'] ?? null,
                        'expires_at' => isset($page['expires_in'])
                            ? now()->addSeconds($page['expires_in'])->toIso8601String()
                            : null,
                        'refresh_token' => $page['refresh_token'] ?? null,
                    ])),
                    'is_active' => true,
                    'disconnected_at' => null,
                    // Whoever just authorized holds the login from now on.
                    'client_connected_at' => $context->isGuest() ? now() : null,
                ],
            );

            /**
             * Every recorded metric failure was caused by the page token this
             * import just replaced, so none of them can still be true.
             */
            $this->health->reset($account);

            /**
             * The user-level grant, narrowed by what this Page withheld. Meta's
             * consent screen lets someone share a Page while holding a
             * permission back on it, so two Pages from one authorization can
             * legitimately disagree about what they can do.
             */
            $this->scopes->reset($account);
            $this->scopes->recordGranted(
                $account,
                $page['granted_scopes'] ?? null,
                $page['missing_scopes'] ?? [],
            );

            if ($account->social === 'facebook') {
                SubscribeFacebookWebhooks::dispatch($account);
            }

            $this->dispatcher->dispatch(WebhookEvent::AccountConnected, $space, [
                'account_id' => $account->id,
                'social' => $account->social,
                'display_name' => $account->display_name,
            ]);

            // A product event is about a member at the keyboard. A client on a
            // connect link is nobody we track, even if they happen to be
            // signed in to Zilfu in the same browser.
            if (! $context->isGuest()) {
                $this->events->handle($request, 'account_connected', [
                    'social' => $account->social,
                    'first' => ! $hadAccounts && $account->wasRecentlyCreated,
                ]);
            }

            if ($account->wasRecentlyCreated) {
                $hadAccounts = true;
            }

            $imported[] = $account;
        }

        /**
         * A member's login is read as the complete list of pages it can reach,
         * so anything missing lost access. A client's login returns only their
         * own pages; reconciling against it would disconnect every other page
         * the agency manages on the platform.
         */
        if (! $context->isGuest()) {
            $space->accounts()
                ->where('social', $social)
                ->whereNotIn('sid', $pageIds)
                ->whereNull('disconnected_at')
                // A client-held account was never reachable through the
                // agency's login, so its absence here says nothing about it.
                ->whereNull('client_connected_at')
                ->update(['disconnected_at' => now()]);
        }

        return $imported;
    }
}
