<?php

namespace App\Actions;

use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EnsurePersonalSpace
{
    /** Provision an owned workspace once, without changing any existing workspace. */
    public function handle(User $user): Space
    {
        return DB::transaction(function () use ($user): Space {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $space = $owner->spaces()->oldest('id')->first();

            if ($space !== null) {
                return $space;
            }

            $suffix = "'s Organization";
            $organization = $owner->organizations()->firstOrCreate([], [
                'name' => Str::substr($owner->name, 0, 255 - Str::length($suffix)).$suffix,
            ]);

            return $owner->spaces()->create([
                'name' => 'Personal Space',
                'organization_id' => $organization->id,
            ]);
        });
    }
}
