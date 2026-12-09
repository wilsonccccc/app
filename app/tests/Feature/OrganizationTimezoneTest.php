<?php

use App\Enums\OrganizationRole;
use App\Enums\PostStatus;
use App\Models\Account;
use App\Models\Organization;
use App\Models\Post;
use App\Models\Slot;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;

function organizationTimezoneMigration(): Illuminate\Database\Migrations\Migration
{
    return require database_path('migrations/2026_09_14_033914_add_timezone_to_organizations_table.php');
}

it('migrates the distinct non UTC timezone from active spaces and retains legacy values', function () {
    $single = Organization::factory()->create();
    $repeated = Organization::factory()->create();
    $utc = Organization::factory()->create();
    $empty = Organization::factory()->create();

    foreach ([[$single, ['UTC', 'Europe/Rome']], [$repeated, ['Europe/Lisbon', 'Europe/Lisbon', 'UTC']], [$utc, ['UTC', null, '']]] as [$organization, $zones]) {
        foreach ($zones as $zone) {
            $space = Space::factory()->for($organization)->create();
            DB::table('spaces')->where('id', $space->id)->update(['timezone' => $zone]);
        }
    }

    $deleted = Space::factory()->for($single)->create();
    DB::table('spaces')->where('id', $deleted->id)->update(['timezone' => 'Asia/Tokyo']);
    $deleted->delete();
    $before = DB::table('spaces')->pluck('timezone', 'id')->all();

    $migration = organizationTimezoneMigration();
    $migration->down();
    $migration->up();

    expect($single->fresh()->timezone)->toBe('Europe/Rome')
        ->and($repeated->fresh()->timezone)->toBe('Europe/Lisbon')
        ->and($utc->fresh()->timezone)->toBe('UTC')
        ->and($empty->fresh()->timezone)->toBe('UTC')
        ->and(DB::table('spaces')->pluck('timezone', 'id')->all())->toBe($before)
        ->and($deleted->restore())->toBeTrue()
        ->and($deleted->fresh()->timezone)->toBe('Europe/Rome');
});

it('stops on conflicting timezones before changing the schema', function () {
    $organization = Organization::factory()->create();
    foreach (['Europe/Rome', 'Asia/Tokyo'] as $zone) {
        $space = Space::factory()->for($organization)->create();
        DB::table('spaces')->where('id', $space->id)->update(['timezone' => $zone]);
    }
    $migration = organizationTimezoneMigration();
    $migration->down();

    expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'Conflicting space timezones')
        ->and(Schema::hasColumn('organizations', 'timezone'))->toBeFalse();
});

it('lets the organization owner update every space without moving scheduled posts', function () {
    $organization = Organization::factory()->create(['timezone' => 'Europe/Rome']);
    $spaces = Space::factory()->for($organization)->for($organization->user)->count(2)->create();
    $account = Account::factory()->for($spaces[1])->create();
    $post = Post::factory()->for($account)->for($organization->user)->create([
        'status' => PostStatus::Scheduled,
        'scheduled_at' => '2026-10-01 12:00:00',
    ]);
    $scheduledAt = $post->fresh()->scheduled_at->timestamp;

    $this->actingAs($organization->user)
        ->withUnencryptedCookie('space_id', (string) $spaces[1]->id)
        ->put('/settings/organization', ['name' => $organization->name, 'timezone' => 'Asia/Makassar'])
        ->assertSessionHasNoErrors()->assertRedirect();

    expect($organization->fresh()->timezone)->toBe('Asia/Makassar')
        ->and($spaces[0]->fresh()->timezone)->toBe('Asia/Makassar')
        ->and($spaces[1]->fresh()->timezone)->toBe('Asia/Makassar')
        ->and($post->fresh()->scheduled_at->timestamp)->toBe($scheduledAt);

    $this->get('/settings/organization')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('settings/organization')->where('timezone', 'Asia/Makassar'));

    $this->getJson('/api/spaces')->assertJsonPath('data.0.timezone', 'Asia/Makassar')
        ->assertJsonPath('data.1.timezone', 'Asia/Makassar');

    $this->postJson('/api/spaces', ['name' => 'New space'])->assertCreated()
        ->assertJsonPath('data.timezone', 'Asia/Makassar');

    $this->get('/posts')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('auth.spaces.0.timezone', 'Asia/Makassar'));
});

it('does not permit a space endpoint to change the shared timezone', function () {
    $space = Space::factory()->create();
    $this->actingAs($space->user)->putJson('/api/spaces/'.$space->id, ['timezone' => 'Asia/Tokyo'])
        ->assertUnprocessable()->assertJsonValidationErrors('timezone');
    expect($space->organization->fresh()->timezone)->toBe('UTC');
});

it('restricts timezone changes to the current organization owner', function () {
    $space = Space::factory()->create();
    $manager = User::factory()->create();
    $space->members()->attach($manager, ['permissions' => OrganizationRole::Manager->permissionValues(), 'joined_at' => now()]);
    $ownOrganization = $manager->currentOrganization();

    $this->actingAs($manager)->withUnencryptedCookie('space_id', (string) $space->id)
        ->put('/settings/organization', ['name' => 'Agency', 'timezone' => 'Asia/Tokyo'])->assertForbidden();

    expect($space->organization->fresh()->timezone)->toBe('UTC')
        ->and($ownOrganization->fresh()->timezone)->toBe('UTC');
});

it('validates the timezone', function ($timezone) {
    $space = Space::factory()->create();
    $this->actingAs($space->user)->withUnencryptedCookie('space_id', (string) $space->id)
        ->put('/settings/organization', ['name' => 'Agency', 'timezone' => $timezone])
        ->assertSessionHasErrors('timezone');
    expect($space->organization->fresh()->timezone)->toBe('UTC');
})->with(['invalid' => ['Not/AZone'], 'blank' => [''], 'null' => [null]]);

it('uses the organization timezone for recurring slots even when the legacy space value is UTC', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-09-14 00:00:00', 'UTC'));
    $organization = Organization::factory()->create(['timezone' => 'Asia/Makassar']);
    $space = Space::factory()->for($organization)->for($organization->user)->create();
    Slot::factory()->for($space)->create(['day_of_week' => 1, 'time' => '09:00']);

    $this->actingAs($organization->user)->getJson('/api/spaces/'.$space->id.'/queue')
        ->assertSuccessful()->assertJsonPath('data.0.datetime', '2026-09-14T01:00:00+00:00');
});
