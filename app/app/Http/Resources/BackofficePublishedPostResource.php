<?php

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Post */
class BackofficePublishedPostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $account = $this->account;
        $space = $account?->space;
        $activityAt = CarbonImmutable::parse($this->activity_at, 'UTC');

        return [
            'id' => $this->id,
            'published_at' => $this->published_at?->toISOString(),
            'activity_at' => $activityAt->toISOString(),
            'status' => $this->status->value,
            'created_with' => $this->created_with,
            'date' => $activityAt->toDateString(),
            'user' => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ] : null,
            'account' => $account ? [
                'id' => $account->id,
                'social' => $account->social,
                'display_name' => $account->display_name,
                'handler' => $account->handler,
                'avatar' => $account->avatar,
            ] : null,
            'space' => $space ? [
                'id' => $space->id,
                'name' => $space->name,
            ] : null,
        ];
    }
}
