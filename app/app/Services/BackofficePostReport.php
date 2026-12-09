<?php

namespace App\Services;

use App\Enums\PostStatus;
use App\Http\Requests\Backoffice\IndexPostRequest;
use App\Http\Resources\BackofficePublishedPostResource;
use App\Models\Account;
use App\Models\Organization;
use App\Models\Post;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BackofficePostReport
{
    private const PER_PAGE = 50;

    private const POST_DATE = 'CASE WHEN posts.status = 1 THEN COALESCE(posts.published_at, posts.scheduled_at, posts.created_at) ELSE COALESCE(posts.scheduled_at, posts.created_at) END';

    public function data(IndexPostRequest $request, ?Organization $organization = null): array
    {
        $filters = $request->validated();
        $filters['statuses'] = array_values(array_unique(array_map('intval', $filters['statuses'])));
        $from = CarbonImmutable::parse($filters['from'], 'UTC')->startOfDay();
        $to = CarbonImmutable::parse($filters['to'], 'UTC')->startOfDay();
        $query = Post::query()
            ->whereNull('posts.parent_id')
            ->whereNull('posts.metadata->imported_at')
            ->whereIn('posts.status', $filters['statuses'])
            ->whereRaw('('.self::POST_DATE.') >= ?', [$from])
            ->whereRaw('('.self::POST_DATE.') < ?', [$to->addDay()]);

        if ($organization !== null) {
            $query->whereHas('account.space', fn (Builder $space) => $space->where('organization_id', $organization->id));
        }

        if (! empty($filters['account_id'])) {
            $filters['account_id'] = (string) $filters['account_id'];
            $query->where('posts.account_id', $filters['account_id']);
        }

        $posts = (clone $query)
            ->select('posts.*')->selectRaw(self::POST_DATE.' as activity_at')
            ->with(['user:id,name,email', 'account:id,space_id,social,display_name,handler,avatar', 'account.space:id,name'])
            ->orderByDesc('activity_at')->latest('posts.id')
            ->paginate(self::PER_PAGE)
            ->appends($filters);
        $activity = $this->postActivity($query, $from, $to);

        return [
            'filters' => $filters,
            ...($organization !== null ? [
                'account_options' => Account::query()
                    ->whereHas('space', fn (Builder $space) => $space->where('organization_id', $organization->id))
                    ->with('space:id,name')
                    ->orderBy('display_name')->orderBy('id')
                    ->get(['id', 'space_id', 'display_name', 'handler', 'social'])
                    ->map(fn (Account $account): array => [
                        'value' => (string) $account->id,
                        'label' => ($account->display_name ?: $account->handler ?: 'Account #'.$account->id)
                            .' ('.$account->social.') — '.$account->space->name,
                    ])->all(),
            ] : []),
            'status_options' => array_map(fn (PostStatus $status): array => [
                'value' => $status->value,
                'label' => $status === PostStatus::PendingApproval ? 'Pending approval' : $status->name,
            ], PostStatus::cases()),
            'published_per_day' => $activity['days'],
            'posts_by_social' => $activity['socials'],
            'published_posts' => BackofficePublishedPostResource::collection($posts),
        ];
    }

    /** @param Builder<Post> $query */
    private function postActivity(Builder $query, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $date = 'DATE('.self::POST_DATE.')';
        $counts = (clone $query)->leftJoin('accounts', 'accounts.id', '=', 'posts.account_id')
            ->selectRaw($date.' as date, posts.status, accounts.social, COUNT(*) as count')
            ->groupByRaw($date.', posts.status, accounts.social')->get();
        $countsByDate = $counts->groupBy('date');

        $days = [];
        for ($day = $from; $day <= $to; $day = $day->addDay()) {
            $rows = $countsByDate->get($day->toDateString(), collect());
            $days[] = [
                'date' => $day->toDateString(),
                'count' => (int) $rows->sum('count'),
                'statuses' => $this->statusCounts($rows),
                'socials' => $rows->whereNotNull('social')->groupBy('social')
                    ->map(fn ($rows, string $social): array => ['social' => $social, 'count' => (int) $rows->sum('count')])
                    ->sortByDesc('count')->values()->all(),
            ];
        }

        $socials = $counts->whereNotNull('social')->groupBy('social')
            ->map(fn (Collection $rows, string $social): array => [
                'social' => $social,
                'count' => (int) $rows->sum('count'),
                'statuses' => $this->statusCounts($rows),
            ])
            ->sortByDesc('count')->values()->all();

        return ['days' => $days, 'socials' => $socials];
    }

    /** @param Collection<int, Post> $rows */
    private function statusCounts(Collection $rows): array
    {
        $statuses = [];
        foreach (PostStatus::cases() as $status) {
            $statuses['status_'.$status->value] = (int) $rows
                ->filter(fn (Post $row): bool => $row->status === $status)
                ->sum('count');
        }

        return $statuses;
    }
}
