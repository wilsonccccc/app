<?php

namespace App\Services;

use App\Enums\Plan;
use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\PostUsage;
use App\Models\Space;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PostQuota
{
    public function __construct(private AccountQuota $accountQuota) {}

    /**
     * Published usage belongs to the original owner and creation month forever,
     * even when its post, account or space is deleted. A unique post ID makes
     * recording a successful publish safe to repeat on a job retry.
     */
    public function recordPublished(Post $post, Space $space): void
    {
        if ($post->parent_id !== null || ($post->metadata['imported_at'] ?? null) !== null) {
            return;
        }

        PostUsage::query()->firstOrCreate(['post_id' => $post->id], [
            'owner_id' => $space->user_id,
            'space_id' => $space->id,
            'quota_month' => $post->created_at->copy()->utc()->startOfMonth()->toDateString(),
        ]);
    }

    public function postsUsedThisMonth(User $owner): int
    {
        return $this->countedThisMonth()->where('owner_id', $owner->id)->count();
    }

    /**
     * Each published root costs one durable usage record. Non-draft roots
     * without a record still reserve one post, including approval requests and
     * errors. Imports and thread replies are free. The union keeps all readers
     * consistent and counts the reservation-to-published transition only once.
     * Creation month remains the accounting period, with a UTC boundary.
     */
    private function countedThisMonth(): Builder
    {
        $month = Carbon::now('UTC')->startOfMonth();
        $reservations = Post::query()
            ->join('accounts', 'accounts.id', '=', 'posts.account_id')
            ->join('spaces', 'spaces.id', '=', 'accounts.space_id')
            ->whereNull('spaces.deleted_at')
            ->where('posts.status', '!=', PostStatus::Draft)
            ->whereNull('posts.metadata->imported_at')
            ->where('posts.created_at', '>=', $month)
            ->whereNull('posts.parent_id')
            ->whereNotExists(PostUsage::query()->select('id')->whereColumn('post_usage.post_id', 'posts.id'))
            ->select('spaces.user_id as owner_id', 'spaces.id as space_id');

        $published = PostUsage::query()
            ->where('quota_month', '>=', $month->toDateString())
            ->where('quota_month', '<', $month->copy()->addMonth()->toDateString())
            ->select('owner_id', 'space_id');

        return DB::query()->fromSub($reservations->unionAll($published), 'quota_usage');
    }

    /**
     * @param  array<int, int>  $ownerIds
     * @return Collection<int, int>
     */
    public function postsUsedThisMonthFor(array $ownerIds): Collection
    {
        if ($ownerIds === []) {
            return collect();
        }

        return $this->countedThisMonth()
            ->whereIn('owner_id', $ownerIds)
            ->groupBy('owner_id')
            ->selectRaw('owner_id, count(*) as total')
            ->pluck('total', 'owner_id')
            ->map(fn ($total) => (int) $total);
    }

    /**
     * Includes historical usage for deleted spaces when their IDs are supplied.
     * An owner's total can exceed the sum for their currently visible spaces.
     *
     * @param  array<int, int>  $spaceIds
     * @return Collection<int, int>
     */
    public function postsUsedThisMonthBySpace(array $spaceIds): Collection
    {
        if ($spaceIds === []) {
            return collect();
        }

        return $this->countedThisMonth()
            ->whereIn('space_id', $spaceIds)
            ->groupBy('space_id')
            ->selectRaw('space_id, count(*) as total')
            ->pluck('total', 'space_id')
            ->map(fn ($total) => (int) $total);
    }

    public function monthlyLimit(User $owner): ?int
    {
        if ($owner->hasUnlimitedPlan()) {
            return null;
        }

        return $this->accountQuota->currentPlan($owner)->monthlyPostLimit();
    }

    /**
     * Posts left in the owner's pool this month, or null when the plan is uncapped.
     */
    public function remainingThisMonth(User $owner): ?int
    {
        $limit = $this->monthlyLimit($owner);

        if ($limit === null) {
            return null;
        }

        return max(0, $limit - $this->postsUsedThisMonth($owner));
    }

    public function canCreatePost(User $owner): bool
    {
        return $this->canCreatePosts($owner, 1);
    }

    /**
     * Whether the owner has room for a submission that costs `$count` posts —
     * one per account it targets. Checked as a whole because creation is
     * all-or-nothing: a three-account post never lands partially.
     */
    public function canCreatePosts(User $owner, int $count): bool
    {
        $remaining = $this->remainingThisMonth($owner);

        return $remaining === null || $count <= $remaining;
    }

    /**
     * The 422 shown when a submission costing `$needed` posts doesn't fit.
     *
     * Says how short the pool is when some of the month is left, so a fan-out isn't
     * rejected with a message claiming the whole month is spent. Counts in "posts",
     * never "slots" — slots are the recurring weekly posting times, a different
     * feature entirely, and the accounts UI already spends the word on the account cap.
     *
     * Only a Free owner or one with no plan ever reads this: every paid plan is
     * uncapped, and so is the free trial (it is Pro), so there is no monthly
     * limit left to hit. An owner with no plan is told to choose one, since their
     * limit is zero rather than spent. Someone returned to Free after prior paid
     * access instead gets context that earlier posts this month still count,
     * because otherwise the wall reads as though they simply overran a Free
     * allowance. Partial-capacity fan-out keeps the ordinary remaining-posts
     * explanation.
     */
    public function limitMessage(User $owner, int $needed = 1): string
    {
        $label = $this->currentPlanLabel($owner);
        $remaining = $this->remainingThisMonth($owner) ?? 0;

        if (! $owner->hasUnlimitedPlan() && $this->accountQuota->currentPlan($owner) === Plan::None) {
            return 'Choose a plan to create posts.';
        }

        $offer = 'Upgrade to create more.';

        if ($remaining < 1) {
            $limit = $this->monthlyLimit($owner);

            if ($owner->hasUsedTrial() && ! ($owner->subscription('default')?->valid() ?? false)) {
                return "Your previous trial or paid access has ended, so you're now on the Free plan. Its {$limit}-post monthly limit includes posts created earlier this month. Upgrade to create more.";
            }

            return "You've hit the {$label} plan limit of {$limit} posts this month. {$offer}";
        }

        $noun = $needed === 1 ? 'post' : 'posts';
        $verb = $remaining === 1 ? 'is' : 'are';

        return "This counts as {$needed} {$noun} (one per account) but only {$remaining} {$verb} left on your {$label} plan this month. {$offer}";
    }

    public function currentPlanLabel(User $owner): string
    {
        if ($owner->hasGiftedPlan()) {
            return 'Gifted';
        }

        if ($owner->hasUnlimitedPlan()) {
            return 'Unlimited';
        }

        return $this->accountQuota->currentPlan($owner)->label();
    }
}
