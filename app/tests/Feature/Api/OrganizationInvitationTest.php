<?php

use App\Enums\Plan;
use App\Mail\Workspace\OrganizationInvitationMail;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Space;
use App\Models\User;
use App\Services\TeamMemberQuota;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\mock;

beforeEach(function () {
    Mail::fake();
    config([
        'stripe.prices.pro' => 'price_pro_test',
        'stripe.prices.business' => 'price_business_test',
        'stripe.prices.scale' => 'price_scale_test',
    ]);
});

function invitationOrganization(bool $withSpace = true): Organization
{
    $factory = Organization::factory();
    $organization = ($withSpace ? $factory->withSpace() : $factory)->create();
    $organization->user->forceFill(['is_gifted' => true])->save();

    return $organization;
}

it('owner can invite a new email', function () {
    $organization = invitationOrganization();

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations", [
            'email' => 'new@example.com',
            'role' => 'creator',
        ])
        ->assertCreated()
        ->assertJsonFragment(['email' => 'new@example.com', 'role' => 'creator']);

    $this->assertDatabaseHas('organization_invitations', [
        'organization_id' => $organization->id,
        'email' => 'new@example.com',
        'invited_by_user_id' => $organization->user_id,
    ]);

    Mail::assertQueued(OrganizationInvitationMail::class, fn ($mail) => $mail->hasTo('new@example.com'));
});

it('normalizes an invited email to lowercase', function () {
    $organization = invitationOrganization();

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations", [
            'email' => 'Invitee@Example.com',
            'role' => 'creator',
        ])
        ->assertCreated()
        ->assertJsonFragment(['email' => 'invitee@example.com']);

    $this->assertDatabaseHas('organization_invitations', [
        'organization_id' => $organization->id,
        'email' => 'invitee@example.com',
    ]);

    Mail::assertQueued(OrganizationInvitationMail::class, fn ($mail) => $mail->hasTo('invitee@example.com'));
});

it('accepts an exact standard role bundle from an older client', function () {
    $organization = invitationOrganization();

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations", [
            'email' => 'older-client@example.com',
            'permissions' => ['edit_posts', 'create_posts'],
        ])
        ->assertCreated()
        ->assertJsonFragment(['role' => 'creator']);
});

it('non-owner cannot invite', function () {
    $organization = invitationOrganization();
    $other = User::factory()->create();

    $this->actingAs($other)
        ->postJson("/api/organizations/{$organization->id}/invitations", ['email' => 'new@example.com'])
        ->assertForbidden();
});

it('member cannot invite', function () {
    $organization = invitationOrganization();
    $member = User::factory()->create();
    $organization->members()->attach($member->id, ['joined_at' => now()]);

    $this->actingAs($member)
        ->postJson("/api/organizations/{$organization->id}/invitations", ['email' => 'new@example.com'])
        ->assertForbidden();
});

it('lets a member with manage_team invite', function () {
    $organization = invitationOrganization();
    $member = User::factory()->create();
    $organization->members()->attach($member->id, [
        'permissions' => ['manage_team'],
        'joined_at' => now(),
    ]);

    $this->actingAs($member)
        ->postJson("/api/organizations/{$organization->id}/invitations", [
            'email' => 'new@example.com',
            'role' => 'creator',
        ])
        ->assertCreated();
});

it('rejects duplicate pending invitations to the same email', function () {
    $organization = invitationOrganization();
    OrganizationInvitation::factory()->for($organization)->create(['email' => 'dup@example.com']);

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations", ['email' => 'Dup@Example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('rejects inviting an existing member', function () {
    $organization = invitationOrganization();
    $member = User::factory()->create(['email' => 'member@example.com']);
    $organization->members()->attach($member->id, ['joined_at' => now()]);

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations", ['email' => 'Member@Example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('rejects inviting the owner', function () {
    $organization = invitationOrganization();

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations", ['email' => $organization->user->email])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('owner can revoke a pending invitation', function () {
    $organization = invitationOrganization();
    $invitation = OrganizationInvitation::factory()->for($organization)->create();

    $this->actingAs($organization->user)
        ->deleteJson("/api/organizations/{$organization->id}/invitations/{$invitation->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('organization_invitations', ['id' => $invitation->id]);
});

it('owner can resend an invitation', function () {
    $organization = invitationOrganization();
    $invitation = OrganizationInvitation::factory()->for($organization)->create(['expires_at' => now()->subDay()]);
    $oldToken = $invitation->token;

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations/{$invitation->id}/resend")
        ->assertSuccessful();

    $invitation->refresh();
    expect($invitation->token)->not->toBe($oldToken);
    expect($invitation->expires_at->isFuture())->toBeTrue();
    Mail::assertQueued(OrganizationInvitationMail::class);
});

it('throttles sending invitations after 20 calls per minute and isolates other users', function () {
    Mail::fake();

    $organization = invitationOrganization();
    $otherOrganization = invitationOrganization();
    $invite = fn (Organization $to, int $i) => $this->actingAs($to->user)
        ->postJson("/api/organizations/{$to->id}/invitations", ['email' => "guest{$i}@example.test", 'role' => 'admin']);

    // The team quota may turn some of these away; the limit counts them all the same.
    for ($i = 0; $i < 20; $i++) {
        expect($invite($organization, $i)->status())->not->toBe(429);
    }

    $invite($organization, 20)->assertStatus(429);
    expect($invite($otherOrganization, 0)->status())->not->toBe(429);
});

it('throttles resend after 3 calls per minute', function () {
    $organization = invitationOrganization();
    $invitation = OrganizationInvitation::factory()->for($organization)->create();

    $this->actingAs($organization->user);

    for ($i = 0; $i < 3; $i++) {
        $this->postJson("/api/organizations/{$organization->id}/invitations/{$invitation->id}/resend")
            ->assertSuccessful();
    }

    $this->postJson("/api/organizations/{$organization->id}/invitations/{$invitation->id}/resend")
        ->assertStatus(429);
});

it('cannot resend an accepted invitation', function () {
    $organization = invitationOrganization();
    $invitation = OrganizationInvitation::factory()->for($organization)->accepted()->create();

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations/{$invitation->id}/resend")
        ->assertUnprocessable();
});

it('lists pending invitations for owner', function () {
    $organization = Organization::factory()->withSpace()->create();
    OrganizationInvitation::factory()->for($organization)->count(2)->create();
    OrganizationInvitation::factory()->for($organization)->accepted()->create();

    $this->actingAs($organization->user)
        ->getJson("/api/organizations/{$organization->id}/invitations")
        ->assertSuccessful()
        ->assertJsonCount(2, 'data');
});

/**
 * Two spaces, one organization, one seat: the duplicate is caught even though
 * the owner may be thinking in terms of the second client's workspace.
 */
it('rejects a second invitation to the same email across the organization', function () {
    $owner = User::factory()->gifted()->create();
    $first = Space::factory()->for($owner)->create();
    $second = Space::factory()->for($owner)->create();

    expect($second->organization_id)->toBe($first->organization_id);

    $this->actingAs($owner)
        ->postJson("/api/organizations/{$first->organization_id}/invitations", [
            'email' => 'dup@example.com',
            'role' => 'creator',
        ])
        ->assertCreated();

    $this->actingAs($owner)
        ->postJson("/api/organizations/{$second->organization_id}/invitations", [
            'email' => 'dup@example.com',
            'role' => 'approver',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('no longer answers the space-scoped invitation routes', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/invitations", [
            'email' => 'legacy@example.com',
            'permissions' => ['create_posts'],
        ])
        ->assertNotFound();

    $this->actingAs($space->user)->getJson("/api/spaces/{$space->id}/invitations")->assertNotFound();
});

/**
 * An accepted invitation keeps its row, and one address gets one row per
 * organization — so re-inviting someone who joined and was later removed has
 * to land on that row rather than collide with it.
 */
it('re-invites an address whose earlier invitation was accepted', function () {
    $organization = invitationOrganization();
    $spent = OrganizationInvitation::factory()
        ->for($organization)
        ->accepted()
        ->create(['email' => 'freelancer@example.com']);

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations", [
            'email' => 'freelancer@example.com',
            'role' => 'creator',
        ])
        ->assertCreated();

    expect($organization->invitations()->count())->toBe(1);
    expect($spent->fresh()->isPending())->toBeTrue();
    expect($spent->fresh()->permissions->pluck('value')->all())->toBe(['create_posts', 'edit_posts']);
});

it('still refuses a second invitation while the first is pending', function () {
    $organization = invitationOrganization();
    OrganizationInvitation::factory()
        ->for($organization)
        ->create(['email' => 'freelancer@example.com']);

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations", [
            'email' => 'freelancer@example.com',
            'role' => 'creator',
        ])
        ->assertJsonValidationErrors('email');
});

it('refuses to invite into an organization that holds no spaces', function () {
    $organization = invitationOrganization(false);

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations", [
            'email' => 'new@example.com',
            'role' => 'creator',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect($organization->invitations()->count())->toBe(0);
    Mail::assertNothingQueued();
});

it('blocks new invitations on Free and creates no pending invitation', function () {
    $organization = Organization::factory()->withSpace()->create();

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations", [
            'email' => 'new@example.com',
            'role' => 'creator',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email')
        ->assertJsonPath('errors.email.0', 'Team invitations require a paid plan.');

    expect($organization->invitations()->count())->toBe(0);
    Mail::assertNothingQueued();
});

it('rechecks the owner entitlement before persisting an invitation', function () {
    $organization = invitationOrganization();
    $quota = mock(TeamMemberQuota::class);
    $quota->shouldReceive('canInviteMembers')->once()->andReturnTrue();
    $quota->shouldReceive('canInviteMembersForUpdate')->once()->andReturnFalse();

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations", [
            'email' => 'racing-lapse@example.com',
            'role' => 'creator',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Team invitations require a paid plan.');

    expect($organization->invitations()->count())->toBe(0);
    Mail::assertNothingQueued();
});

it('allows invitations on every paid plan', function (Plan $plan) {
    $organization = Organization::factory()->withSpace()->create();
    $organization->user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.$plan->value,
        'stripe_status' => 'active',
        'stripe_price' => $plan->priceId(),
        'quantity' => 1,
    ]);

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations", [
            'email' => $plan->value.'@example.com',
            'role' => 'creator',
        ])
        ->assertCreated();
})->with([
    'Pro' => Plan::Pro,
    'Business' => Plan::Business,
    'Scale' => Plan::Scale,
]);

it('blocks resend but still permits revoke after the owner returns to Free', function () {
    $organization = Organization::factory()->withSpace()->create();
    $invitation = OrganizationInvitation::factory()->for($organization)->create();
    $oldToken = $invitation->token;

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations/{$invitation->id}/resend")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Team invitations require a paid plan.');

    expect($invitation->fresh()->token)->toBe($oldToken);

    $this->deleteJson("/api/organizations/{$organization->id}/invitations/{$invitation->id}")
        ->assertNoContent();
});

it('rechecks the owner entitlement before updating a resent invitation', function () {
    $organization = invitationOrganization();
    $invitation = OrganizationInvitation::factory()->for($organization)->create();
    $oldToken = $invitation->token;
    $quota = mock(TeamMemberQuota::class);
    $quota->shouldReceive('canInviteMembersForUpdate')->once()->andReturnFalse();

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations/{$invitation->id}/resend")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Team invitations require a paid plan.');

    expect($invitation->fresh()->token)->toBe($oldToken);
    Mail::assertNothingQueued();
});

it('uses the organization owner plan rather than a gifted manager plan', function () {
    $organization = Organization::factory()->withSpace()->create();
    $manager = User::factory()->gifted()->create();
    $organization->allMembers()->attach($manager->id, [
        'permissions' => ['manage_team'],
        'joined_at' => now(),
    ]);

    $this->actingAs($manager)
        ->postJson("/api/organizations/{$organization->id}/invitations", [
            'email' => 'new@example.com',
            'role' => 'creator',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Team invitations require a paid plan.');
});

it('treats trials grace periods past due and gifted access as paid equivalents', function (string $status, ?string $endsAt, bool $gifted) {
    $organization = Organization::factory()->withSpace()->create();
    $organization->user->forceFill(['is_gifted' => $gifted])->save();

    if (! $gifted) {
        $organization->user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_'.$status,
            'stripe_status' => $status,
            'stripe_price' => Plan::Pro->priceId(),
            'quantity' => 1,
            'trial_ends_at' => $status === 'trialing' ? now()->addWeek() : null,
            'ends_at' => $endsAt === 'future' ? now()->addWeek() : null,
        ]);
    }

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/invitations", [
            'email' => $status.'@example.com',
            'role' => 'creator',
        ])
        ->assertCreated();
})->with([
    'trial' => ['trialing', null, false],
    'grace period' => ['canceled', 'future', false],
    'past due retry' => ['past_due', null, false],
    'gifted' => ['gifted', null, true],
]);
