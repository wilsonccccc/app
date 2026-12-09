<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Team membership moves from the space to the organization.
 *
 * A member used to be invited into one space at a time, which meant an agency
 * onboarding a freelancer repeated the invitation once per client and repeated
 * it again for every space created afterwards. Membership now hangs off the
 * organization, so joining grants access to every space the organization holds,
 * today's and tomorrow's.
 *
 * Permissions collapse with it: a user who held different permissions in
 * different spaces of the same organization gets the *union* of them. The
 * alternative — intersecting — would silently strip someone mid-job, and there
 * is no third answer that keeps per-space granularity once the column is gone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_members', function (Blueprint $table) {
            $table->id();
            $table->json('permissions')->nullable();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('joined_at');
            $table->timestamps();
            $table->unique(['organization_id', 'user_id']);
        });

        Schema::create('organization_invitations', function (Blueprint $table) {
            $table->id();
            $table->json('permissions')->nullable();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('email');
            $table->string('token', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'email']);
        });

        $this->migrateMembers();
        $this->migrateInvitations();

        Schema::dropIfExists('space_members');
        Schema::dropIfExists('space_invitations');
    }

    public function down(): void
    {
        Schema::create('space_members', function (Blueprint $table) {
            $table->id();
            $table->json('permissions')->nullable();
            $table->foreignId('space_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('joined_at');
            $table->timestamps();
            $table->unique(['space_id', 'user_id']);
        });

        Schema::create('space_invitations', function (Blueprint $table) {
            $table->id();
            $table->json('permissions')->nullable();
            $table->foreignId('space_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('email');
            $table->string('token', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->unique(['space_id', 'email']);
        });

        /** One row per space: the organization-wide grant fans back out. */
        $spacesByOrganization = DB::table('spaces')->whereNull('deleted_at')->get(['id', 'organization_id'])
            ->groupBy('organization_id');

        foreach (DB::table('organization_members')->get() as $member) {
            foreach ($spacesByOrganization->get($member->organization_id, collect()) as $space) {
                DB::table('space_members')->insert([
                    'space_id' => $space->id,
                    'user_id' => $member->user_id,
                    'permissions' => $member->permissions,
                    'joined_at' => $member->joined_at,
                    'created_at' => $member->created_at,
                    'updated_at' => $member->updated_at,
                ]);
            }
        }

        /**
         * Invitations land on the organization's first space only. Fanning a
         * single token out to every space would mint duplicate rows sharing one
         * unique token, and the token is what an outstanding email carries.
         */
        foreach (DB::table('organization_invitations')->get() as $invitation) {
            $space = $spacesByOrganization->get($invitation->organization_id, collect())->first();

            if ($space === null) {
                continue;
            }

            DB::table('space_invitations')->insert([
                'space_id' => $space->id,
                'invited_by_user_id' => $invitation->invited_by_user_id,
                'email' => $invitation->email,
                'permissions' => $invitation->permissions,
                'token' => $invitation->token,
                'expires_at' => $invitation->expires_at,
                'accepted_at' => $invitation->accepted_at,
                'created_at' => $invitation->created_at,
                'updated_at' => $invitation->updated_at,
            ]);
        }

        Schema::dropIfExists('organization_invitations');
        Schema::dropIfExists('organization_members');
    }

    /**
     * Deleted spaces are deliberately absent.
     *
     * A membership is a grant on whatever the row points at, and promoting one
     * that only ever pointed at a deleted space would widen it into access to
     * every live space the organization holds — spaces that member was never
     * invited to. Skipping the row leaves them exactly where they are today,
     * with nothing to reach. `down()` reads the same live-only set.
     *
     * @return Collection<int, int>
     */
    private function organizationByLiveSpace(): Collection
    {
        return DB::table('spaces')->whereNull('deleted_at')->pluck('organization_id', 'id');
    }

    private function migrateMembers(): void
    {
        $owners = DB::table('organizations')->pluck('user_id', 'id');
        $organizationBySpace = $this->organizationByLiveSpace();

        /** @var array<string, array<string, mixed>> */
        $merged = [];

        foreach (DB::table('space_members')->orderBy('id')->get() as $row) {
            $organizationId = $organizationBySpace[$row->space_id] ?? null;

            if ($organizationId === null || ($owners[$organizationId] ?? null) === $row->user_id) {
                continue;
            }

            $key = $organizationId.':'.$row->user_id;
            $permissions = json_decode($row->permissions ?? '[]', true) ?: [];

            if (! isset($merged[$key])) {
                $merged[$key] = [
                    'organization_id' => $organizationId,
                    'user_id' => $row->user_id,
                    'permissions' => $permissions,
                    'joined_at' => $row->joined_at,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ];

                continue;
            }

            $merged[$key]['permissions'] = array_values(array_unique(
                array_merge($merged[$key]['permissions'], $permissions)
            ));
            $merged[$key]['joined_at'] = min($merged[$key]['joined_at'], $row->joined_at);
        }

        foreach (array_chunk($merged, 500) as $chunk) {
            DB::table('organization_members')->insert(array_map(
                fn (array $row) => [...$row, 'permissions' => json_encode($row['permissions'])],
                $chunk
            ));
        }
    }

    /**
     * Pending invitations keep their token so links already in someone's inbox
     * still resolve. Where the same address was invited to two spaces of one
     * organization, the newest invitation wins and carries the union.
     */
    private function migrateInvitations(): void
    {
        $organizationBySpace = $this->organizationByLiveSpace();

        /** @var array<string, array<string, mixed>> */
        $merged = [];

        foreach (DB::table('space_invitations')->whereNull('accepted_at')->orderBy('id')->get() as $row) {
            $organizationId = $organizationBySpace[$row->space_id] ?? null;

            if ($organizationId === null) {
                continue;
            }

            $key = $organizationId.':'.mb_strtolower($row->email);
            $permissions = json_decode($row->permissions ?? '[]', true) ?: [];

            $merged[$key] = [
                'organization_id' => $organizationId,
                'invited_by_user_id' => $row->invited_by_user_id,
                'email' => $row->email,
                'permissions' => array_values(array_unique(array_merge(
                    $merged[$key]['permissions'] ?? [],
                    $permissions
                ))),
                'token' => $row->token,
                'expires_at' => $row->expires_at,
                'accepted_at' => null,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        }

        foreach (array_chunk($merged, 500) as $chunk) {
            DB::table('organization_invitations')->insert(array_map(
                fn (array $row) => [...$row, 'permissions' => json_encode($row['permissions'])],
                $chunk
            ));
        }
    }
};
