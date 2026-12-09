<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property \App\Models\User $resource
 */
class OrganizationMemberResource extends JsonResource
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
            'role' => $this->whenPivotLoaded('organization_members', fn () => $this->pivot->role()?->value),
            'permissions' => $this->whenPivotLoaded('organization_members', fn () => $this->pivot->permissions?->pluck('value')->all() ?? []),
            'joined_at' => $this->whenPivotLoaded('organization_members', fn () => $this->pivot->joined_at),
            'is_suspended' => $this->whenPivotLoaded('organization_members', fn () => $this->pivot->quota_suspended_at !== null),
        ];
    }
}
