<?php

namespace App\Providers;

use App\Actions\ActivateSubscriptionAccess;
use App\Actions\AdoptSubscriptionPaymentMethod;
use App\Enums\Plan;
use App\Mail\Billing\SubscriptionCancelledForNonPayment;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Services\AccountParker;
use App\Services\AccountQuota;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use App\Services\FreeTrial;
use App\Services\OAuth\OAuthManager;
use App\Services\Publishing\PublishManager;
use App\Services\SubscriptionLapse;
use App\Services\TeamMembershipManager;
use App\Support\SentryUser;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookHandled;
use Laravel\Passport\Passport;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;
use Laravel\Sanctum\Events\TokenAuthenticated;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * The metric health recorder is `scoped` rather than `singleton` on
     * purpose. It remembers which metrics a driver flagged during this run so
     * the post fetch cannot clear them again, and the queue worker calls
     * forgetScopedInstances() before reserving each job — so that memory dies
     * with the run it belongs to instead of leaking into the next account's.
     *
     * The analytics manager is `scoped` for the same reason: it memoises each
     * account's metric catalogue, and a memo held by a queue worker for the
     * length of its process would both grow with every account it ever touched
     * and outlive any change to the account it was built from.
     */
    public function register(): void
    {
        $this->app->singleton(OAuthManager::class);
        $this->app->singleton(PublishManager::class);
        $this->app->scoped(AnalyticsManager::class);
        $this->app->singleton(AccountQuota::class);
        $this->app->scoped(MetricHealthRecorder::class);

        Cashier::ignoreRoutes();

        /**
         * A card that fails on the day a trial converts must not cost the
         * customer their plan while Stripe is still retrying it. With this flag
         * a past_due subscription keeps passing active() → valid() →
         * onPaidPlan(), so the plan caps hold and every plan label, quota
         * message and swap action stays correct through the retry window with
         * no special-casing anywhere.
         *
         * What bounds it lives in the Stripe dashboard, not here: dunning is
         * set to cancel the subscription once Smart Retries are exhausted, and
         * that cancellation is the only thing that ends the access this line
         * extends. The two ship together or a card that never charges buys a
         * plan forever.
         */
        Cashier::keepPastDueSubscriptionsActive();

        /**
         * The device authorization grant is for callers with no browser —
         * smart TVs, CLIs. Nothing here wants it: the MCP connector is an
         * authorization code flow, and Passport's device routes would
         * otherwise stand open at /oauth/device with no view bound to render
         * them, which is a 500 rather than a page. Set during register()
         * because Passport reads it while registering routes in its own boot().
         */
        Passport::$deviceCodeGrantEnabled = false;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // A page behind a feature flag that is off should look like it does
        // not exist, rather than answer Pennant's default 400.
        EnsureFeaturesAreActive::whenInactive(fn () => abort(404));

        /**
         * Sanctum's token, extended with the two columns that let one of them
         * be the account's revealable API key. Authentication is unchanged.
         */
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        /**
         * Dev tunnels (localtunnel, cloudflared) terminate TLS at their edge
         * and forward plain HTTP from loopback, so X-Forwarded-Proto has to be
         * honoured or every generated URL comes out as http://. Production has
         * the same shape behind the Caddy ingress, configured by TRUSTED_PROXIES.
         * Set here rather than in bootstrap/app.php because that closure runs
         * at kernel resolution, before the environment is loaded.
         */
        if ($this->app->environment('local')) {
            TrustProxies::at(['127.0.0.1', '::1']);
        } elseif ($proxies = config('app.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : explode(',', $proxies));
        }

        $this->configurePassport();

        /**
         * Name the account on error reports, as early as anything can know it.
         * Two events because two guards announce themselves differently: the
         * session guard fires Authenticated, while Sanctum's request guard
         * fires only its own TokenAuthenticated, so an API request would
         * otherwise report against nobody. Queued jobs run under neither and
         * carry their own id in instead (see App\Jobs\Middleware\IdentifyUser).
         */
        Event::listen(function (Authenticated $event): void {
            SentryUser::identify($event->user->getAuthIdentifier());
        });

        Event::listen(function (TokenAuthenticated $event): void {
            SentryUser::identify($event->token->tokenable_id);
        });

        /**
         * Everything the Stripe subscription lifecycle owes the app, on a
         * single listener. Cashier invokes every WebhookHandled listener on
         * every delivery, so a second registration would only repeat this
         * closure's guard clauses; the event type is matched once here and the
         * branches live in their own methods below.
         *
         * WebhookHandled rather than WebhookReceived: the latter dispatches
         * before Cashier's own handler runs, so a listener that threw would
         * both 500 the Stripe request and stop subscription state mirroring,
         * and the local row would not yet reflect the event either way — which
         * every branch here reads. Registered as a closure because event
         * auto-discovery is off (bootstrap/app.php never calls withEvents()),
         * so a class in app/Listeners would sit there and never fire.
         *
         * Nothing here is queued. Each branch is a few bounded queries — any
         * number of accounts is parked in one UPDATE — and running them inline
         * means a failure is a failed delivery that Stripe retries, rather than
         * enforcement that silently never happened. Both branches are
         * idempotent, so those retries cost nothing.
         */
        Event::listen(function (WebhookHandled $event): void {
            $data = $event->payload['data']['object'] ?? [];

            /** Subscription events name their customer; customer events are the customer. */
            $customerId = $data['customer'] ?? (($data['object'] ?? null) === 'customer' ? ($data['id'] ?? null) : null);

            if (! is_string($customerId)) {
                return;
            }

            /**
             * Resolved before the branching so the event types stay listed in
             * one place, at the cost of an indexed lookup on the deliveries
             * this ignores — invoices, charges — which is cheap beside the
             * writes Cashier's own handler has already made by now.
             *
             * A deleted account leaves its Stripe customer behind, still
             * emitting events that resolve to nobody. Unguarded that is a fatal
             * raised inside the webhook, which Stripe reads as a failed
             * delivery and retries on a schedule for days.
             */
            $user = Cashier::findBillable($customerId);

            if (! $user) {
                return;
            }

            match ($event->payload['type'] ?? null) {
                'customer.subscription.created',
                'customer.subscription.updated' => $this->handleSubscriptionLive($user, $data),
                'customer.subscription.deleted' => $this->handleSubscriptionEnded($user, $data),
                /** Cashier has just synced the default payment method off this event. */
                'customer.updated' => app(FreeTrial::class)->reportConversion($user),
                default => null,
            };
        });

        RateLimiter::for('signin', function (Request $request) {
            $email = Str::lower((string) $request->input('email'));

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip()),
                Limit::perMinute(20)->by($request->ip()),
            ];
        });

        RateLimiter::for('signup', function (Request $request) {
            return Limit::perMinute(3)->by($request->ip());
        });

        RateLimiter::for('oauth', function (Request $request) {
            return $request->user()
                ? Limit::perMinute(20)->by('oauth|user|'.$request->user()->id)
                : Limit::perMinute(10)->by('oauth|ip|'.$request->ip());
        });

        /**
         * The provider return trip and page picker, which an agency's client
         * reaches signed out. Separate from `oauth` so the guest budget can be
         * looser than Google sign-in's: several clients of one agency can sit
         * behind one office IP. Named limiters key by name, so a guest IP gets
         * 30/min on the callback and another 30/min on the picker. Members get
         * 20/min on the callback, a bucket apart from `oauth`'s, and stay
         * unthrottled on the picker, as before.
         */
        RateLimiter::for('oauth-callback', function (Request $request) {
            return $request->user()
                ? Limit::perMinute(20)->by('oauth|user|'.$request->user()->id)
                : Limit::perMinute(30)->by('oauth-guest|ip|'.$request->ip());
        });

        RateLimiter::for('oauth-import', function (Request $request) {
            return $request->user()
                ? Limit::none()
                : Limit::perMinute(30)->by('oauth-guest|ip|'.$request->ip());
        });

        /**
         * Client connect link pages, budgeted per link so clients sharing an
         * IP do not starve each other, with a loose per-IP ceiling on top.
         */
        RateLimiter::for('connect', function (Request $request) {
            return [
                Limit::perMinute(20)->by('connect|link|'.hash('sha256', (string) $request->route('token'))),
                Limit::perMinute(120)->by('connect|ip|'.$request->ip()),
            ];
        });

        /**
         * Media upload links an assistant hands to a person. Like `connect`,
         * the link is the only credential, so it is budgeted per link with a
         * per-IP ceiling on top. Each file costs two requests, one to sign and
         * one to append, which is why the link's budget is this roomy.
         */
        RateLimiter::for('uploads', function (Request $request) {
            return [
                Limit::perMinute(120)->by('uploads|link|'.hash('sha256', (string) $request->route('session'))),
                Limit::perMinute(300)->by('uploads|ip|'.$request->ip()),
            ];
        });

        /**
         * Discovery and dynamic client registration for the MCP server.
         *
         * Loose on purpose: these requests come from the connector vendor's
         * servers, so one IP stands for every customer connecting at once, and
         * a tight per-IP limit would lock out the tenth of them rather than an
         * attacker. Registration is bounded by the redirect allow-list in
         * config/mcp.php instead — a client can only be created against a host
         * we named — and this is here so the endpoint cannot be hammered.
         */
        RateLimiter::for('mcp-oauth', function (Request $request) {
            return Limit::perMinute(60)->by('mcp-oauth|'.$request->ip());
        });

        /**
         * Every message is a paid call to the AI provider, and one message can
         * run several tool steps, so the chat gets a budget of its own.
         */
        RateLimiter::for('assistant', function (Request $request) {
            return Limit::perMinute(20)->by('assistant|'.$request->user()?->id);
        });

        RateLimiter::for('api', function (Request $request) {
            $token = $request->user()?->currentAccessToken();
            $key = $token?->id ?? $request->user()?->id ?? $request->ip();

            return Limit::perMinute(120)->by('api|'.$key);
        });

        /**
         * The MCP endpoint, per token like `api` but in a bucket of its own:
         * an assistant working through a long task should not use up the
         * budget of the scripts that share its key, nor they its.
         */
        RateLimiter::for('mcp', function (Request $request) {
            $token = $request->user()?->currentAccessToken();
            $key = $token?->id ?? $request->user()?->id ?? $request->ip();

            return Limit::perMinute(120)->by('mcp|'.$key);
        });

        RateLimiter::for('publish', function (Request $request) {
            return Limit::perMinute(30)->by('publish|'.$request->user()->id);
        });

        RateLimiter::for('link-preview', function (Request $request) {
            return Limit::perMinute(30)->by('link-preview|'.$request->user()->id);
        });

        /**
         * A new invitation emails an address of the sender's choosing. The team
         * quota caps how many can be pending, not how often one is sent and
         * revoked, so this is what keeps the route from being a mail cannon.
         */
        RateLimiter::for('invite', function (Request $request) {
            return Limit::perMinute(20)->by('invite|'.$request->user()->id);
        });

        RateLimiter::for('invite-resend', function (Request $request) {
            $invitation = $request->route('invitation');
            $key = is_object($invitation) ? $invitation->id : $request->user()->id;

            return Limit::perMinute(3)->by('invite-resend|'.$key);
        });

        Scramble::configure()
            ->routes(fn (Route $route) => Str::startsWith($route->uri, 'api/'))
            /**
             * The landing app owns the API reference UI. Scramble generates and
             * serves the OpenAPI document. Both arguments are mandatory —
             * `expose(ui: false)` on its own drops the document route as well.
             */
            ->expose(
                ui: false,
                document: fn (Router $router, $action) => $router->get('docs/api.json', $action)->name('scramble.docs.document'),
            )
            ->withDocumentTransformers(function (OpenApi $openApi) {
                /**
                 * Pinned rather than read from app.name: the CI export runs off
                 * .env.example, which titled the published document "Laravel".
                 */
                $openApi->info->title = 'Zilfu';

                $openApi->secure(
                    SecurityScheme::http('bearer')
                );
            });
    }

    /**
     * A subscription Stripe reports as live.
     *
     * @param  array<string, mixed>  $data  the `data.object` of the webhook payload
     */
    private function handleSubscriptionLive(User $user, array $data): void
    {
        $this->latchTrialStart($user, $data);

        app(ActivateSubscriptionAccess::class)->handle($user);
        app(AdoptSubscriptionPaymentMethod::class)->handle($user, $data['default_payment_method'] ?? null);
    }

    /**
     * The end of a plan, by either road: a cancellation that ran out its grace
     * period, or a card that exhausted Stripe's Smart Retries and had the
     * subscription canceled by dunning. Both arrive as this one event, which is
     * why it is the only park trigger.
     *
     * Cashier's handler has already run skipTrial()->markAsCanceled() on the
     * local row by the time WebhookHandled dispatches, so the cap the parker
     * reads is the one that now applies — no plan's, or Free's for an account
     * that still holds the legacy Free plan, in every case but a gifted
     * account, which the parker leaves alone.
     *
     * Parking happens here rather than at the owner's next sign-in on purpose:
     * enforcement that waits to be seen is enforcement you dodge by not
     * looking.
     *
     * @param  array<string, mixed>  $data  the `data.object` of the webhook payload
     */
    private function handleSubscriptionEnded(User $user, array $data): void
    {
        app(AccountParker::class)->park($user);
        app(TeamMembershipManager::class)->suspend($user);

        /**
         * A trial that ran out has its own email (Resend's trial-ended flow),
         * and the non-payment one would be wrong for it: there was never a
         * charge to fail, whatever reason Stripe records for the cancellation.
         */
        if (app(FreeTrial::class)->reportEnd($user, $data)) {
            return;
        }

        $this->notifyNonPaymentCancellation($user, $data);
    }

    /**
     * Tell the owner a subscription ended because it went unpaid.
     *
     * The billable is always the one to tell: subscriptions live on the user
     * who owns the workspace, and members never pay, so the owner is reached
     * without looking for them.
     *
     * Sent last, after the enforcement it describes has happened, so a lookup
     * that throws here costs a redelivery and nothing else. The cache key is
     * what keeps those redeliveries — and Stripe's own duplicates — from
     * mailing twice: a subscription id is cancelled exactly once in its life.
     * A gifted owner keeps their access whatever the subscription does, so a
     * mail saying it was taken away would be wrong.
     *
     * @param  array<string, mixed>  $data  the `data.object` of the webhook payload
     */
    private function notifyNonPaymentCancellation(User $user, array $data): void
    {
        if ($user->hasGiftedPlan() || ! isset($data['id'])) {
            return;
        }

        if (! app(SubscriptionLapse::class)->endedForNonPayment($data)) {
            return;
        }

        if (! Cache::add('subscription-cancelled-mail:'.$data['id'], true, now()->addDays(30))) {
            return;
        }

        $price = $user->subscriptions()->where('stripe_id', $data['id'])->value('stripe_price');
        $plan = Plan::fromStripePrice($price);

        Mail::to($user)->send(new SubscriptionCancelledForNonPayment($user, $plan->isPaid() ? $plan : null));
    }

    /**
     * Latch the once-ever trial the moment a checkout actually converts.
     *
     * Stamping at session creation instead would burn the customer's only
     * trial on a Stripe Checkout they abandoned, which is the common case, and
     * there is no support reset to undo it — so conversion is the only safe
     * moment to write this.
     *
     * It writes users.trial_started_at and never users.trial_ends_at: Cashier
     * owns the latter and nulls it inside the very handler that creates the
     * subscription. forceFill because the column is kept out of $fillable —
     * like is_gifted, only privileged code writes it.
     *
     * @param  array<string, mixed>  $data  the `data.object` of the webhook payload
     */
    private function latchTrialStart(User $user, array $data): void
    {
        if (! isset($data['trial_end']) || $user->hasUsedTrial()) {
            return;
        }

        $user->forceFill([
            'trial_started_at' => isset($data['trial_start'])
                ? Carbon::createFromTimestamp($data['trial_start'])
                : now(),
        ])->save();
    }

    /**
     * Passport serves one caller: OAuth clients reaching the MCP server, which
     * today means Claude's custom connectors. It is not the API's
     * authentication — that is Sanctum, and stays Sanctum.
     */
    private function configurePassport(): void
    {
        /**
         * Registered here rather than left to laravel/mcp, which declares it
         * from `Mcp::oauthRoutes()`. That call lives in routes/ai.php, and a
         * production box with cached routes never executes route files — so on
         * exactly the deploys that matter the scope would not exist, and the
         * consent screen would ask permission for nothing.
         */
        Passport::tokensCan([
            'mcp:use' => 'Read and write your posts, accounts, schedule and analytics',
        ]);

        /**
         * Passport ships no consent screen of its own; laravel/mcp does, and
         * `vendor:publish --tag=mcp-views` put it in resources/views/mcp.
         */
        Passport::authorizationView('mcp.authorize');

        /**
         * Short access token, long refresh. A connector refreshes unattended,
         * so the access token's life is only how long a stolen one is worth
         * something, while the refresh token's is how long someone can go
         * without being asked to approve the connector again.
         */
        Passport::tokensExpireIn(now()->addDays(15));
        Passport::refreshTokensExpireIn(now()->addMonths(6));
    }
}
