<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the backoffice users listing. Expects `subscriptions` loaded,
 * the `accounts_count` / `created_posts_count` aggregates selected, and the
 * plan `quota` stamped on by the controller, so the page costs no query per row.
 */
class BackofficeUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'created_at' => $this->created_at->toISOString(),
            'last_activity_at' => $this->last_activity_at?->toISOString(),
            'plan_label' => $this->quota['plan_label'],
            'is_gifted' => $this->quota['is_gifted'],
            'subscription_status' => $this->quota['subscription_status'],
            'subscribed' => $this->quota['subscribed'],
            'accounts_count' => $this->accounts_count,
            'max_connectable_accounts' => $this->quota['max_connectable_accounts'],
            'posts_used_this_month' => $this->quota['posts_used_this_month'],
            'monthly_post_limit' => $this->quota['monthly_post_limit'],
            'created_posts_count' => $this->created_posts_count,
        ];
    }
}
