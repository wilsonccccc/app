<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewRoundResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'decision' => $this->decision,
            'publish_now' => $this->publish_now,
            'requested_at' => $this->requested_at,
            'decided_at' => $this->decided_at,
            'scheduled_at' => $this->scheduled_at,
            'requested_by' => $this->whenLoaded('requester', fn () => [
                'id' => $this->requester?->id,
                'name' => $this->requester?->name ?: $this->requester?->email,
            ]),
            'decided_by' => $this->whenLoaded('decider', fn () => [
                'id' => $this->decider?->id,
                'name' => $this->decider?->name ?: $this->decider?->email,
            ]),
        ];
    }
}
