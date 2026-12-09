<?php

namespace App\Http\Controllers\Api;

use App\Enums\WebhookEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Accounts\UpdateAccountRequest;
use App\Http\Resources\AccountResource;
use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use App\Services\AccountQuota;
use App\Services\Comments\UnsubscribeCommentWebhooks;
use App\Services\WebhookDispatcher;
use App\Traits\RespondsToInertia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

class AccountController extends Controller
{
    use RespondsToInertia;

    /**
     * List accounts.
     */
    public function index(Space $space): AnonymousResourceCollection
    {
        Gate::authorize('view', $space);

        return AccountResource::collection($space->accounts);
    }

    /**
     * List Pinterest boards.
     */
    public function boards(Space $space, Account $account): JsonResponse
    {
        Gate::authorize('editPosts', $space);

        $account = $space->accounts()->findOrFail($account->id);

        $session = json_decode($account->session, true);

        $response = Http::withToken($session['access_token'])
            ->get('https://api.pinterest.com/v5/boards')
            ->throw()
            ->json();

        $boards = collect($response['items'] ?? [])->map(fn (array $board) => [
            'id' => $board['id'],
            'name' => $board['name'],
            'description' => $board['description'] ?? null,
            'image' => $board['media']['image_cover_url'] ?? null,
        ]);

        return response()->json(['data' => $boards]);
    }

    /**
     * Activate or deactivate an account.
     *
     * Deactivating parks the account: it stops publishing and disappears from
     * the composer and the bio page, while the connection itself, its posts and
     * its analytics stay intact. Activating one again is refused when your plan
     * has no free slot left, since a parked account still occupies one.
     */
    public function update(UpdateAccountRequest $request, Space $space, Account $account, AccountQuota $quota): AccountResource|RedirectResponse|JsonResponse
    {
        // The check destroy() runs, and like it against the account's own space
        // rather than the one in the URL: pairing your space id with a foreign
        // account must not hand you someone else's roster.
        Gate::authorize('update', $account);

        $activate = $request->boolean('is_active');

        /**
         * Counting free slots and then taking one are two statements, so two
         * tabs — or a retry racing itself — can both read room and both take
         * it, leaving the owner over cap until the next lapse re-parks them.
         * Locking the owner row serialises every activation for that owner,
         * which is the narrowest lock that works: the accounts themselves are
         * the wrong subject, since each request counts a different row in and
         * so they never contend.
         */
        $message = DB::transaction(function () use ($account, $activate, $quota): ?string {
            // Only a real off -> on transition needs a slot. Re-sending `true`
            // for an already-active account must not be refused by a count that
            // includes the account itself.
            if ($activate && ! $account->is_active) {
                $owner = $account->space->user;
                User::whereKey($owner->getKey())->lockForUpdate()->first();

                $max = $quota->maxConnectableAccounts($owner);

                // Active accounts, not rows: AccountQuota counts every row,
                // parked ones included, so a row count here would leave a full
                // plan unable to bring any parked account back.
                if ($max !== null && $owner->accounts()->where('accounts.is_active', true)->count() >= $max) {
                    $accounts = $max === 1 ? 'account' : 'accounts';

                    return "Your plan covers {$max} active {$accounts}. Deactivate another one first, or upgrade your plan.";
                }
            }

            // `quota_parked_at` is not fillable because the system owns it, and
            // clearing it here is the point: an account the user switches back
            // on is no longer parked, so nothing may restore it on their behalf
            // later. Switching one off leaves the column null, and that null is
            // what marks the choice as the user's own rather than the plan's.
            $account->forceFill($activate
                ? ['is_active' => true, 'quota_parked_at' => null]
                : ['is_active' => false])->save();

            return null;
        });

        if ($message !== null) {
            return $this->inertiaOr(
                $request,
                fn () => redirect()->back()->with('error', $message),
                fn () => response()->json(['message' => $message], 422),
            );
        }

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => new AccountResource($account),
        );
    }

    /**
     * Disconnect an account.
     */
    public function destroy(Request $request, Space $space, Account $account): Response|RedirectResponse
    {
        Gate::authorize('delete', $account);

        $payload = [
            'account_id' => $account->id,
            'social' => $account->social,
            'display_name' => $account->display_name,
        ];

        $account->delete();

        app(UnsubscribeCommentWebhooks::class)->handle($account);

        app(WebhookDispatcher::class)->dispatch(WebhookEvent::AccountDisconnected, $space, $payload);

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => response()->noContent(),
        );
    }
}
