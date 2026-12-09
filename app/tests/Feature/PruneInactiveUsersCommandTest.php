<?php

use App\Console\Commands\PruneInactiveUsersCommand;
use App\Mail\Account\InactiveAccountDeletionWarning;
use App\Mail\Internal\InactiveUsersPruned;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    config(['mail.admin_emails' => ['admin@example.com']]);
});

function quietUser(array $attributes = []): User
{
    return User::factory()->create([
        'created_at' => now()->subDays(200),
        'last_activity_at' => now()->subDays(120),
        ...$attributes,
    ]);
}

test('it warns an inactive user once and stamps the warning', function () {
    $user = quietUser();
    $active = User::factory()->create(['last_activity_at' => now()]);

    $this->artisan('users:prune-inactive')->assertSuccessful();
    $this->artisan('users:prune-inactive')->assertSuccessful();

    Mail::assertQueued(InactiveAccountDeletionWarning::class, 1);
    Mail::assertQueued(InactiveAccountDeletionWarning::class, fn ($mail) => $mail->hasTo($user->email)
        && $mail->deletesOn->isSameDay(now()->addDays(14)));
    Mail::assertQueued(InactiveUsersPruned::class, fn ($mail) => $mail->warned === [$user->email]);

    expect($user->fresh()->inactivity_warned_at)->not->toBeNull()
        ->and($active->fresh()->inactivity_warned_at)->toBeNull();
});

test('it deletes a warned user only after the grace period', function () {
    $due = quietUser(['inactivity_warned_at' => now()->subDays(14)]);
    $waiting = quietUser(['inactivity_warned_at' => now()->subDays(13)]);

    $this->artisan('users:prune-inactive')->assertSuccessful();

    $this->assertModelMissing($due);
    $this->assertModelExists($waiting);
    Mail::assertNotQueued(InactiveAccountDeletionWarning::class);
    Mail::assertQueued(InactiveUsersPruned::class, fn ($mail) => $mail->deleted === [$due->email]);
});

test('a user who came back keeps their account and is warned afresh later', function () {
    $user = quietUser(['inactivity_warned_at' => now()->subDays(20), 'last_activity_at' => now()->subDays(3)]);

    $this->artisan('users:prune-inactive')->assertSuccessful();

    $this->assertModelExists($user);
    expect($user->fresh()->inactivity_warned_at)->toBeNull();
    Mail::assertNotQueued(InactiveAccountDeletionWarning::class);
    Mail::assertNotQueued(InactiveUsersPruned::class);
});

test('it caps deletions per run', function () {
    User::factory()->count(PruneInactiveUsersCommand::MAX_DELETIONS + 1)->create([
        'created_at' => now()->subDays(200),
        'last_activity_at' => now()->subDays(120),
        'inactivity_warned_at' => now()->subDays(20),
    ]);

    $this->artisan('users:prune-inactive')->assertSuccessful();

    expect(User::count())->toBe(1);
});

test('dry run changes nothing', function () {
    $due = quietUser(['inactivity_warned_at' => now()->subDays(20)]);
    $unwarned = quietUser();

    $this->artisan('users:prune-inactive --dry-run')
        ->expectsOutputToContain('Users to delete')
        ->assertSuccessful();

    $this->assertModelExists($due);
    expect($unwarned->fresh()->inactivity_warned_at)->toBeNull();
    Mail::assertNotQueued(InactiveAccountDeletionWarning::class);
    Mail::assertNotQueued(InactiveUsersPruned::class);
});

test('the warning email renders', function () {
    $user = quietUser(['name' => 'Dana']);

    $html = (new InactiveAccountDeletionWarning($user, now()->setDate(2027, 1, 9)))->render();

    expect($html)->toContain('Dana')->toContain('January 9, 2027')->toContain(route('login'));
});
