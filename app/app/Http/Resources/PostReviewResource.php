<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property \App\Models\PostReview $resource
 */
class PostReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'post_id' => $this->post_id,
            'decision' => $this->decision,
            'publish_now' => $this->publish_now,
            'requested_at' => $this->requested_at,
            'decided_at' => $this->decided_at,
            'scheduled_at' => $this->scheduled_at,
            'requested_by' => $this->whenLoaded('requester', fn () => [
                'id' => $this->requester?->id,
                'name' => $this->requester?->name ?: $this->requester?->email,
            ]),
            'decided_by' => $this->resolveDecidedBy(),
            'comments' => ReviewCommentResource::collection($this->whenLoaded('comments')),
            'rounds' => ReviewRoundResource::collection($this->whenLoaded('rounds')),
            'post' => $this->when(
                $this->resource->relationLoaded('post'),
                fn () => $this->post ? PostResource::make($this->post)->resolve($request) : null,
            ),
        ];
    }

    /**
     * @return array{type: string, name: string|null}|null
     */
    private function resolveDecidedBy(): ?array
    {
        if ($this->decided_by_user_id !== null) {
            return [
                'type' => 'member',
                'name' => $this->decider?->name ?: $this->decider?->email,
            ];
        }

        return null;
    }
}
