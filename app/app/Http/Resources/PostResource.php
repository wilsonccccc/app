<?php

namespace App\Http\Resources;

use App\Enums\Analytics\MetricScope;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\Metrics\MetricDefinition;
use App\Services\Analytics\Reporting\CollectionStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'content' => $this->content,
            'created_with' => $this->created_with,
            'status' => $this->status,
            'order' => $this->order,
            'scheduled_at' => $this->scheduled_at,
            'published_at' => $this->published_at,
            'metadata' => $this->metadata,
            'type' => $this->whenLoaded('media', fn () => match (true) {
                $this->media->count() > 1 => 'carousel',
                $this->media->count() === 1 => $this->media->first()->type->value,
                default => 'text',
            }),
            'cluster_id' => $this->cluster_id,
            'parent_id' => $this->parent_id,
            'user_id' => $this->user_id,
            'account_id' => $this->account_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'analytics' => $this->analytics,
            'analytics_metrics' => $this->whenLoaded('account', fn (): array => $this->analyticsMetrics()),
            'account' => new AccountResource($this->whenLoaded('account')),
            'children' => PostResource::collection($this->whenLoaded('children')),
            'scheduled_comments' => ScheduledCommentResource::collection($this->whenLoaded('scheduledComments')),
            'media' => MediaResource::collection($this->whenLoaded('media')),
            'review' => $this->whenLoaded('review', fn () => $this->review ? new PostReviewResource($this->review) : null),
        ];
    }

    /**
     * The post's stored metrics, named by its account's own catalogue and
     * gated on the same metric health the analytics surfaces publish.
     *
     * Served alongside the raw `analytics` blob rather than replacing it: the
     * blob is part of the published API and SDK types, while this is the
     * labelled form the UI needs so no client has to keep a second copy of
     * which metrics a platform reports and what they are called.
     *
     * A metric the platform declares but did not deliver carries null, never a
     * zero — the two are the same absence on disk and quoting one as the other
     * is what the whole catalogue exists to prevent. A metric the platform
     * refused carries null for the same reason, even when the blob still holds
     * the number it last delivered: reading the blob unconditionally is how a
     * Facebook Page whose `reach` was flagged `metric_deprecated` came to show
     * "Comments 14 · Shares 3" in the posts feed while the analytics page
     * showed "—" for the very same posts. One app must not hold two opinions
     * about whether a number exists, so the gate here is literally the one the
     * report uses: CollectionStatus::forMetric() at post scope, with
     * MetricStatus::servesValue() as the predicate. Paused therefore still
     * serves its frozen value, exactly as the report does.
     *
     * Each entry names its own status and reason, mirroring the rows of
     * PostList, so a client can say WHY a figure is missing rather than
     * inferring it from a null: "Zilfu has not synced this account yet" and
     * "Instagram no longer reports this metric" are the same null and very
     * different sentences.
     *
     * Resolved once per post but never per post from the database: the
     * catalogue is memoised per account by AnalyticsManager (one instance per
     * request), and
     * the health map is an attribute of the account model the eager load
     * already shares across every post in the page, so a paginated feed costs
     * one driver and one health read per account rather than per row.
     *
     * @return list<array{key: string, label: string, value: int|float|null, status: string, reason: string|null}>
     */
    private function analyticsMetrics(): array
    {
        $set = app(AnalyticsManager::class)->metricSet($this->account);

        if ($set === null) {
            return [];
        }

        $collection = app(CollectionStatus::class);
        $state = $collection->for($this->account, $set)['state'];

        return array_map(function (MetricDefinition $metric) use ($collection, $state): array {
            $health = $collection->forMetric($this->account, $metric->key, $state, MetricScope::Post);

            return [
                'key' => $metric->key,
                'label' => $metric->label,
                'value' => $health['status']->servesValue()
                    ? $this->analytics[$metric->key] ?? null
                    : null,
                'status' => $health['status']->value,
                'reason' => $health['reason'],
            ];
        }, $set->postMetrics());
    }
}
