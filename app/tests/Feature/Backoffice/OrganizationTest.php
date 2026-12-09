<?php

use App\Enums\PostStatus;
use App\Models\Account;
use App\Models\Media;
use App\Models\Organization;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;

/**
 * An organization as the app actually writes one: owned by the user, holding
 * that user's spaces. The factory would otherwise hand the organization to a
 * fresh user of its own, which no write path in the app ever does.
 */
function organizationFor(User $owner): Organization
{
    return $owner->currentOrganization();
}

function spaceIn(Organization $organization, ?User $owner = null): Space
{
    return Space::factory()
        ->for($owner ?? $organization->user)
        ->for($organization)
        ->create();
}

test('admin users can view an organization detail page with its spaces', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $organization = organizationFor($owner);

    $space = spaceIn($organization);
    $account = Account::factory()->for($space)->create();
    $space->members()->attach(User::factory()->create()->id, ['permissions' => [], 'joined_at' => now()]);

    Post::factory()->count(2)->for($owner)->for($account)->create(['status' => PostStatus::Scheduled]);
    Post::factory()->for($owner)->for($account)->create(['status' => PostStatus::Draft]);

    $this->actingAs($admin)
        ->get("/backoffice/organizations/{$organization->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('backoffice/organization')
            ->where('viewed_organization.id', $organization->id)
            ->where('stats.spaces', 1)
            ->where('viewed_organization.owner.email', $owner->email)
            ->where('billing.posts_used_this_month', 2)
            ->where('billing.monthly_post_limit', 15)
            ->where('billing.accounts_used', 1)
            ->has('spaces', 1, fn ($first) => $first
                ->where('id', $space->id)
                ->where('posts_this_month', 2)
                ->where('accounts_count', 1)
                ->missing('members_count')
                ->missing('accounts')
                ->where('owned_by_organization_owner', true)
                ->etc()
            )
            ->etc()
        );
});

test('the detail page flags a space owned by someone other than the organization owner', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $organization = organizationFor($owner);

    spaceIn($organization);
    spaceIn($organization, $stranger);

    $this->actingAs($admin)
        ->get("/backoffice/organizations/{$organization->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('spaces', 2)
            ->where('spaces.0.owned_by_organization_owner', false)
            ->where('spaces.0.owner.email', $stranger->email)
            ->where('spaces.1.owned_by_organization_owner', true)
            ->etc()
        );
});

/**
 * The page is about one organization while the shell around it names another —
 * whichever the viewer's own current space belongs to. `organization` is the
 * shared prop carrying that second one, and naming this page's payload the same
 * shadowed it: the sidebar switcher read the admin payload, found no `people`
 * on it, and took the whole page down with it.
 *
 * The assertion is shape rather than value because backoffice routes carry no
 * `space` middleware, so the shared prop is null here today. It stays true if
 * that ever changes — what must never hold is this page's payload.
 */
test('the detail page leaves the shared organization prop name to the shell', function () {
    $admin = User::factory()->admin()->create();
    $organization = organizationFor(User::factory()->create());
    spaceIn($organization);

    $this->actingAs($admin)
        ->get("/backoffice/organizations/{$organization->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('viewed_organization.id', $organization->id)
            ->where('organization', fn ($shared) => $shared === null || collect($shared)->has('people'))
            ->etc()
        );
});

test('non-admin users cannot view an organization detail page', function () {
    $organization = organizationFor(User::factory()->create());

    $this->actingAs(User::factory()->create())
        ->get("/backoffice/organizations/{$organization->id}")
        ->assertForbidden();
});

/**
 * The section's front door, which the account menu points at. It has no page of
 * its own — the list every other page is reached through is the landing.
 */
test('the backoffice root lands an admin on the users list', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/backoffice')
        ->assertRedirect(route('backoffice.users'));
});

test('the backoffice root is closed to everyone else', function () {
    $this->actingAs(User::factory()->create())
        ->get('/backoffice')
        ->assertForbidden();
});

test('the removed debug endpoints are unavailable', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/backoffice/debug')->assertNotFound();
    $this->post('/backoffice/debug', ['post' => '1'])->assertNotFound();
});

test('the organization detail page lists account counts without account rosters', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $organization = organizationFor($owner);
    $space = spaceIn($organization);

    Account::factory()->count(2)->for($space)->create();

    $this->actingAs($admin)
        ->get("/backoffice/organizations/{$organization->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('backoffice/organization')
            ->has('spaces', 1, fn ($first) => $first
                ->where('id', $space->id)
                ->where('accounts_count', 2)
                ->missing('accounts')
                ->etc()
            )
        );
});

test('the organization detail page charts authored posts by status and platform', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $organization = organizationFor($owner);
    $space = spaceIn($organization);

    $threads = Account::factory()->for($space)->create(['social' => 'threads']);
    $instagram = Account::factory()->for($space)->create(['social' => 'instagram']);

    Post::factory()->count(2)->for($owner)->for($threads)->create();
    Post::factory()->for($owner)->for($threads)->error()->create();
    Post::factory()->for($owner)->for($instagram)->published()->create();

    // Pulled in from the platform for analytics — reported separately.
    Post::factory()->for($owner)->for($instagram)->published()->create([
        'metadata' => ['imported_at' => now()->toIso8601String()],
    ]);

    Post::query()->update(['scheduled_at' => now(), 'published_at' => now()]);

    $this->actingAs($admin)
        ->get("/backoffice/organizations/{$organization->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->missing('post_stats')
            ->has('published_per_day', 37)
            ->where('published_per_day.29.count', 4)
            ->where('published_per_day.29.statuses.status_2', 1)
            ->where('published_per_day.29.socials', [
                ['social' => 'threads', 'count' => 3],
                ['social' => 'instagram', 'count' => 1],
            ])
            ->where('published_posts.meta.total', 4)
        );
});

/**
 * The stats are scoped through the organization's spaces, not through its
 * owner: a space owned by somebody else still belongs to this organization, and
 * its posts are still this organization's work. It is also the case the naive
 * `posts.user_id = owner` filter would get wrong in both directions.
 */
test('the organization post stats count a space owned by somebody else', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $organization = organizationFor($owner);

    $account = Account::factory()->for(spaceIn($organization, $outsider))->create(['social' => 'threads']);
    Post::factory()->for($outsider)->for($account)->create();

    // The owner's own post somewhere else entirely must stay out of it.
    Post::factory()
        ->for($owner)
        ->for(Account::factory()->for(spaceIn(organizationFor($outsider), $owner))->create(['social' => 'threads']))
        ->create();

    Post::query()->update(['scheduled_at' => now(), 'published_at' => now()]);

    $this->actingAs($admin)
        ->get("/backoffice/organizations/{$organization->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('published_per_day.29.count', 1)
            ->where('published_posts.meta.total', 1)
            ->where('published_posts.data.0.account.id', $account->id)
        );
});

test('organization storage counts unique S3 originals across library and posts', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $organization = organizationFor($owner);
    $space = spaceIn($organization);
    $post = Post::factory()->for($owner)->for(Account::factory()->for($space))->create();
    $file = Media::factory()->for($owner)->for($space)->create(['path' => 'media/shared.jpg', 'size' => 1200]);
    Media::factory()->for($owner)->for($space)->for($post)->create(['path' => $file->path, 'size' => 1200]);
    Media::factory()->for($owner)->for($post)->create(['path' => 'imports/image.jpg', 'size' => 800]);
    Media::factory()->for($owner)->for($space)->create(['size' => null]);
    Media::factory()->for($owner)->for($space)->remote()->create();
    Media::factory()->for($owner)->for($space)->create(['disk' => 'local', 'size' => 9000]);
    Media::factory()->for($owner)->create(['size' => 9000]);
    $otherSpace = spaceIn(organizationFor(User::factory()->create()), $owner);
    Media::factory()->for($owner)->for($otherSpace)->create(['size' => 9000]);
    $deletedSpace = spaceIn($organization);
    Media::factory()->for($owner)->for($deletedSpace)->create(['size' => 500]);
    $deletedSpace->delete();

    $this->actingAs($admin)
        ->get("/backoffice/organizations/{$organization->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('media_storage', [
            'files_count' => 4,
            'bytes' => 2500,
            'unknown_size_count' => 1,
        ]));
});

test('organization storage is zero when there are no tracked S3 files', function () {
    $admin = User::factory()->admin()->create();
    $organization = organizationFor(User::factory()->create());

    $this->actingAs($admin)
        ->get("/backoffice/organizations/{$organization->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('media_storage', [
            'files_count' => 0,
            'bytes' => 0,
            'unknown_size_count' => 0,
        ]));
});

test('organization members carry their authored posts across its spaces', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $organization = organizationFor($owner);
    $space = spaceIn($organization);
    $account = Account::factory()->for($space)->create();
    $organization->members()->attach($member->id, ['permissions' => ['create_posts'], 'joined_at' => now()]);

    Post::factory()->count(2)->for($owner)->for($account)->create();
    Post::factory()->for($member)->for($account)->create();

    // Imported posts land on the owner but say nothing about who posted.
    Post::factory()->for($owner)->for($account)->create([
        'metadata' => ['imported_at' => now()->toIso8601String()],
    ]);

    // Posts in another space of the organization are included.
    $elsewhere = Account::factory()->for(spaceIn($organization))->create();
    Post::factory()->for($owner)->for($elsewhere)->create();

    $outside = Account::factory()->for(Space::factory())->create();
    Post::factory()->for($member)->for($outside)->create();
    $root = Post::query()->where('account_id', $account->id)->first();
    Post::factory()->for($member)->for($account)->create([
        'parent_id' => $root->id,
        'cluster_id' => $root->cluster_id,
    ]);

    $this->actingAs($admin)
        ->get("/backoffice/organizations/{$organization->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('members.0.created_posts_count', 3)
            ->where('members.1.created_posts_count', 1)
            ->etc()
        );
});

test('organization members show their role names and are counted once across spaces', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $organization = organizationFor($owner);
    spaceIn($organization);
    spaceIn($organization);

    foreach (\App\Enums\OrganizationRole::assignable() as $role) {
        $member = User::factory()->create();
        $organization->members()->attach($member->id, [
            'permissions' => $role->permissionValues(),
            'joined_at' => now(),
        ]);
    }

    $legacy = User::factory()->create();
    $organization->members()->attach($legacy->id, ['permissions' => [], 'joined_at' => now()]);

    $this->actingAs($admin)->get("/backoffice/organizations/{$organization->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('stats.members', 6)
            ->has('members', 6)
            ->where('members.0.email', $owner->email)
            ->where('members.0.role', 'Owner')
            ->where('members', fn ($members) => collect($members)->pluck('role')->sort()->values()->all()
                === ['Approver', 'Creator', 'Custom', 'Manager', 'Owner', 'Publisher'])
            ->missing('members.0.permissions')
            ->missing('members.1.permissions')
        );
});

test('organization post filters scope chart and pagination to its spaces', function () {
    $admin = User::factory()->admin()->create();
    $organization = organizationFor(User::factory()->create());
    $account = Account::factory()->for(spaceIn($organization))->create();
    Post::factory()->count(51)->for($account)->create(['status' => PostStatus::Error, 'scheduled_at' => '2026-09-11 12:00:00']);
    Post::factory()->for($account)->create(['status' => PostStatus::Draft, 'scheduled_at' => '2026-09-11 12:00:00']);
    Post::factory()->for($account)->create(['status' => PostStatus::Error, 'scheduled_at' => '2026-09-13 00:00:00']);
    Post::factory()->create(['status' => PostStatus::Error, 'scheduled_at' => '2026-09-11 12:00:00']);
    $url = "/backoffice/organizations/{$organization->id}";

    $this->actingAs($admin)->get($url.'?from=2026-09-11&to=2026-09-12&statuses[]=2')
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('filters.statuses', [2])
        ->where('published_per_day.0.count', 51)
        ->where('published_per_day.1.count', 0)
        ->where('published_posts.meta.total', 51)
        ->where('published_posts.links.next', fn ($next) => str_contains($next, $url.'?') && str_contains($next, 'statuses%5B0%5D=2'))
        );

    $this->getJson($url.'?from=invalid')->assertUnprocessable()->assertJsonValidationErrors('from');
});

test('organization account filter scopes the chart and retains all account options', function () {
    $admin = User::factory()->admin()->create();
    $organization = organizationFor(User::factory()->create());
    $account = Account::factory()->for(spaceIn($organization))->create();
    $other = Account::factory()->for(spaceIn($organization))->create();
    $outside = Account::factory()->create();
    Post::factory()->count(51)->for($account)->create(['status' => PostStatus::Error, 'scheduled_at' => '2026-09-11 12:00:00']);
    Post::factory()->for($other)->create(['status' => PostStatus::Error, 'scheduled_at' => '2026-09-11 12:00:00']);
    Post::factory()->for($outside)->create(['status' => PostStatus::Error, 'scheduled_at' => '2026-09-11 12:00:00']);
    $url = "/backoffice/organizations/{$organization->id}?from=2026-09-11&to=2026-09-12&statuses[]=2";

    $this->actingAs($admin)->get($url.'&account_id='.$account->id)
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('filters.account_id', (string) $account->id)
        ->has('account_options', 2)
        ->where('account_options', fn ($options) => collect($options)->pluck('value')->sort()->values()->all()
            === collect([(string) $account->id, (string) $other->id])->sort()->values()->all())
        ->where('published_per_day.0.count', 51)
        ->where('published_per_day.0.statuses.status_2', 51)
        ->where('published_per_day.1.count', 0)
        ->where('published_posts.meta.total', 51)
        ->where('published_posts.links.next', fn ($next) => str_contains($next, 'account_id='.$account->id))
        );

    $this->get($url.'&account_id=')->assertOk()->assertInertia(fn ($page) => $page
        ->where('published_per_day.0.count', 52)
        ->where('published_posts.meta.total', 52)
    );
    $this->get($url.'&account_id='.$outside->id)->assertOk()->assertInertia(fn ($page) => $page
        ->where('published_per_day.0.count', 0)
        ->where('published_posts.meta.total', 0)
    );
    $this->getJson($url.'&account_id=invalid')->assertUnprocessable()->assertJsonValidationErrors('account_id');
});

test('timezone is displayed once on the organization rather than on its spaces', function () {
    $admin = User::factory()->admin()->create();
    $organization = organizationFor(User::factory()->create());
    $organization->update(['timezone' => 'Asia/Makassar']);
    spaceIn($organization);
    spaceIn($organization);

    $this->actingAs($admin)
        ->get("/backoffice/organizations/{$organization->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('viewed_organization.timezone', 'Asia/Makassar')
            ->has('spaces', 2)
            ->missing('spaces.0.timezone')
            ->missing('spaces.1.timezone')
        );
});
