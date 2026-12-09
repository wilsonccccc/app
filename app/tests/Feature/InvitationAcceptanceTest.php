<?php

use App\Mail\Internal\NewUserSignup;
use App\Models\OrganizationInvitation;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

function paidInvitationSpace(?User $owner = null): Space
{
    $owner ??= User::factory()->gifted()->create();
    if (! $owner->hasGiftedPlan()) {
        $owner->forceFill(['is_gifted' => true])->save();
    }

    return Space::factory()->for($owner)->create();
}

it('shows the invitation landing page for a valid token', function () {
    $raw = OrganizationInvitation::generateRawToken();
    $invitation = OrganizationInvitation::factory()
        ->for(paidInvitationSpace()->organization)
        ->withRawToken($raw)
        ->create();

    $this->get("/invitations/{$raw}")
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('invitations/show')
            ->where('status', 'valid')
            ->where('invitation.email', $invitation->email));
});

it('shows status invalid for unknown token', function () {
    $this->get('/invitations/unknown-token-xyz')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->where('status', 'invalid'));
});

it('shows status expired for expired invitation', function () {
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()->expired()->withRawToken($raw)->create();

    $this->get("/invitations/{$raw}")
        ->assertInertia(fn ($page) => $page->where('status', 'expired'));
});

it('shows wrong_user when authenticated as a different email', function () {
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()->withRawToken($raw)->create();
    $other = User::factory()->create(['email' => 'other@example.com']);

    $this->actingAs($other)
        ->get("/invitations/{$raw}")
        ->assertInertia(fn ($page) => $page->where('status', 'wrong_user'));
});

it('logged-in invited user can accept', function () {
    $space = paidInvitationSpace();
    $invited = User::factory()->create(['email' => 'invited@example.com']);
    $raw = OrganizationInvitation::generateRawToken();
    $invitation = OrganizationInvitation::factory()->for($space->organization)->withRawToken($raw)->create(['email' => 'invited@example.com']);

    $this->actingAs($invited)
        ->post("/invitations/{$raw}/accept")
        ->assertRedirect();

    expect($space->fresh()->isMemberedBy($invited))->toBeTrue();
    expect(OrganizationInvitation::find($invitation->id))->toBeNull();
});

it('signup via invitation creates a verified user and joins without a personal space', function () {
    $space = paidInvitationSpace();
    $raw = OrganizationInvitation::generateRawToken();
    $invitation = OrganizationInvitation::factory()->for($space->organization)->withRawToken($raw)->create(['email' => 'new@example.com']);

    $this->post("/invitations/{$raw}/signup", [
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
    ])->assertRedirect();

    $user = User::query()->where('email', 'new@example.com')->firstOrFail();

    expect($user->spaces()->count())->toBe(0);
    expect($user->email_verified_at)->not->toBeNull();
    expect($space->fresh()->isMemberedBy($user))->toBeTrue();
    expect(OrganizationInvitation::find($invitation->id))->toBeNull();
    $this->assertAuthenticatedAs($user);
});

it('notifies admins that an invitation signup came from an invite, not an organic signup', function () {
    Mail::fake();
    config(['mail.admin_emails' => ['admin@example.com']]);

    $space = paidInvitationSpace();
    $space->organization->update(['name' => 'Acme Co']);
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()->for($space->organization)->withRawToken($raw)->create(['email' => 'new@example.com']);

    $this->post("/invitations/{$raw}/signup", [
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
    ])->assertRedirect();

    Mail::assertQueued(NewUserSignup::class, function (NewUserSignup $mail) {
        return $mail->hasTo('admin@example.com')
            && $mail->user->email === 'new@example.com'
            && $mail->invitedToOrganization === 'Acme Co'
            && $mail->envelope()->subject === 'A new user joined from an invitation!';
    });
});

it('signup is rejected when an account already exists for the email', function () {
    User::factory()->create(['email' => 'exists@example.com']);
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()
        ->for(paidInvitationSpace()->organization)
        ->withRawToken($raw)
        ->create(['email' => 'exists@example.com']);

    $this->post("/invitations/{$raw}/signup", [
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
    ])->assertRedirect('/signin');
});

it('expired token cannot be accepted', function () {
    $invited = User::factory()->create(['email' => 'invited@example.com']);
    $raw = OrganizationInvitation::generateRawToken();
    $invitation = OrganizationInvitation::factory()->expired()->withRawToken($raw)->create(['email' => 'invited@example.com']);

    $this->actingAs($invited)
        ->post("/invitations/{$raw}/accept")
        ->assertRedirect("/invitations/{$raw}");

    expect($invitation->fresh()->isAccepted())->toBeFalse();
});

it('expired token cannot be signed up via', function () {
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()->expired()->withRawToken($raw)->create(['email' => 'late@example.com']);

    $this->post("/invitations/{$raw}/signup", [
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
    ])->assertRedirect("/invitations/{$raw}");

    expect(User::query()->where('email', 'late@example.com')->exists())->toBeFalse();
});

it('stores the token hashed in the database', function () {
    $raw = OrganizationInvitation::generateRawToken();
    $invitation = OrganizationInvitation::factory()->withRawToken($raw)->create();

    expect($invitation->token)
        ->not->toBe($raw)
        ->and($invitation->token)
        ->toBe(OrganizationInvitation::hashToken($raw))
        ->and(strlen($invitation->token))
        ->toBe(64);
});

it('a tampered token fails to find the invitation', function () {
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()->withRawToken($raw)->create();

    $this->get('/invitations/'.$raw.'-tampered')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->where('status', 'invalid'));
});

it('does not leak the invited email on an expired-token public view', function () {
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()->expired()->withRawToken($raw)->create(['email' => 'sekret@example.com']);

    $this->get("/invitations/{$raw}")
        ->assertInertia(fn ($page) => $page
            ->where('status', 'expired')
            ->where('invitation.email', null));
});

it('owner can re-invite the same email after acceptance and removal', function () {
    $space = paidInvitationSpace();
    $invited = User::factory()->create(['email' => 'rejoin@example.com']);
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()->for($space->organization)->withRawToken($raw)->create(['email' => 'rejoin@example.com']);

    $this->actingAs($invited)->post("/invitations/{$raw}/accept")->assertRedirect();
    $space->organization->members()->detach($invited->id);

    $this->actingAs($space->user)
        ->postJson("/api/organizations/{$space->organization_id}/invitations", [
            'email' => 'rejoin@example.com',
            'role' => 'creator',
        ])
        ->assertCreated();
});

it('throttles invitation accept after 6 calls per minute', function () {
    $invited = User::factory()->create(['email' => 'invited@example.com']);
    $this->actingAs($invited);

    for ($i = 0; $i < 6; $i++) {
        $this->post('/invitations/never-matches-'.$i.'/accept');
    }

    $this->post('/invitations/anything/accept')->assertStatus(429);
});

it('accept rejects a wrong-account user with a generic message', function () {
    $other = User::factory()->create(['email' => 'somebody-else@example.com']);
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()->withRawToken($raw)->create(['email' => 'invited@example.com']);

    $this->actingAs($other)
        ->post("/invitations/{$raw}/accept")
        ->assertRedirect("/invitations/{$raw}")
        ->assertSessionHas('error', 'This invitation is for a different account.');
});

it('joining reaches every space the organization holds', function () {
    $owner = User::factory()->gifted()->create();
    $first = Space::factory()->for($owner)->create();
    $second = Space::factory()->for($owner)->create();
    $invited = User::factory()->create(['email' => 'invited@example.com']);
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()->for($first->organization)->withRawToken($raw)
        ->create(['email' => 'invited@example.com']);

    $this->actingAs($invited)->post("/invitations/{$raw}/accept")->assertRedirect();

    expect($first->fresh()->isMemberedBy($invited))->toBeTrue();
    expect($second->fresh()->isMemberedBy($invited))->toBeTrue();
});

it('names the organization, not the space, on the landing page', function () {
    $space = paidInvitationSpace();
    $space->organization->update(['name' => 'Kudo Consulting']);
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()->for($space->organization)->withRawToken($raw)->create();

    $this->get("/invitations/{$raw}")
        ->assertInertia(fn ($page) => $page
            ->where('invitation.organization_name', 'Kudo Consulting')
            ->where('invitation.space_count', 1));
});

/**
 * An organization holding no spaces has nothing to grant. Membership is
 * organization-wide, so the invitation offers "every space this organization
 * holds" — and someone who signs up through one gets no space of their own, so
 * joining an empty organization left them with no space at all and every page
 * in the app refusing them. The invitation is refused rather than burned: the
 * owner can create a space and the same link still works.
 */
it('shows no_spaces for an invitation into an organization that holds none', function () {
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()->withRawToken($raw)->create();

    $this->get("/invitations/{$raw}")
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->where('status', 'no_spaces'));
});

it('refuses to accept an invitation into an organization that holds no spaces', function () {
    $invited = User::factory()->create(['email' => 'invited@example.com']);
    $raw = OrganizationInvitation::generateRawToken();
    $invitation = OrganizationInvitation::factory()
        ->withRawToken($raw)
        ->create(['email' => 'invited@example.com']);

    $this->actingAs($invited)
        ->post("/invitations/{$raw}/accept")
        ->assertRedirect("/invitations/{$raw}");

    expect(OrganizationInvitation::find($invitation->id))->not->toBeNull();
    expect($invitation->organization->isMemberedBy($invited))->toBeFalse();
});

it('refuses an invitation signup into an organization that holds no spaces', function () {
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()
        ->withRawToken($raw)
        ->create(['email' => 'invited@example.com']);

    $this->post("/invitations/{$raw}/signup", [
        'name' => 'Invited',
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
    ])->assertRedirect("/invitations/{$raw}");

    /** No account left behind: it would own nothing and belong to nothing. */
    expect(User::query()->where('email', 'invited@example.com')->exists())->toBeFalse();
});

it('keeps a pending invitation but blocks its public acceptance after the owner returns to Free', function () {
    $space = paidInvitationSpace();
    $invited = User::factory()->create(['email' => 'invited@example.com']);
    $raw = OrganizationInvitation::generateRawToken();
    $invitation = OrganizationInvitation::factory()
        ->for($space->organization)
        ->withRawToken($raw)
        ->create(['email' => $invited->email]);

    $space->user->forceFill(['is_gifted' => false])->save();

    $this->get("/invitations/{$raw}")
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('status', 'plan_required')
            ->where('invitation.email', null));

    $this->actingAs($invited)
        ->post("/invitations/{$raw}/accept")
        ->assertRedirect("/invitations/{$raw}");

    expect($invitation->fresh())->not->toBeNull()
        ->and($space->fresh()->isMemberedBy($invited))->toBeFalse();
});

it('does not create an account when a Free organization invitation is submitted through signup', function () {
    $space = Space::factory()->create();
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()
        ->for($space->organization)
        ->withRawToken($raw)
        ->create(['email' => 'blocked@example.com']);

    $this->post("/invitations/{$raw}/signup", [
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
    ])->assertRedirect("/invitations/{$raw}");

    expect(User::query()->where('email', 'blocked@example.com')->exists())->toBeFalse();
});
