<?php

use App\Jobs\FetchPostAnalytics;
use App\Jobs\PublishPost;
use App\Jobs\SubscribeToMailingList;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Support\SentryUser;
use Sentry\State\Scope;

use function Sentry\configureScope;

/** The id error reports would currently carry, or null when they would name nobody. */
function reportedUserId(): ?string
{
    $id = null;

    configureScope(function (Scope $scope) use (&$id): void {
        $id = $scope->getUser()?->getId();
    });

    return $id;
}

function forgetReportedUser(): void
{
    configureScope(function (Scope $scope): void {
        $scope->removeUser();
    });
}

/** Runs a job through its own middleware, the way the queue worker does. */
function throughJobMiddleware(object $job): void
{
    foreach ($job->middleware() as $middleware) {
        $middleware->handle($job, fn () => null);
    }
}

beforeEach(function () {
    forgetReportedUser();
});

afterEach(function () {
    forgetReportedUser();
});

it('names the account and nothing else', function () {
    SentryUser::identify(42);

    $user = null;
    configureScope(function (Scope $scope) use (&$user): void {
        $user = $scope->getUser();
    });

    expect($user?->getId())->toBe('42')
        ->and($user?->getEmail())->toBeNull()
        ->and($user?->getUsername())->toBeNull()
        ->and($user?->getIpAddress())->toBeNull();
});

it('leaves the report anonymous when there is no account to name', function () {
    SentryUser::identify(null);

    expect(reportedUserId())->toBeNull();
});

it('names the signed-in account on a web request', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/settings/api')
        ->assertOk();

    expect(reportedUserId())->toBe((string) $user->id);
});

it('names the account behind an api token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('Test Token')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/spaces')
        ->assertOk();

    expect(reportedUserId())->toBe((string) $user->id);
});

it('names the author of the post a publish job is working on', function () {
    $post = Post::factory()->create(['account_id' => Account::factory()->threads()->create()->id]);

    throughJobMiddleware(new PublishPost($post));

    expect(reportedUserId())->toBe((string) $post->user_id);
});

it('names the space owner for a job that only carries an account', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->create(['space_id' => $space->id]);

    throughJobMiddleware(new FetchPostAnalytics($account));

    expect(reportedUserId())->toBe((string) $space->user_id);
});

it('names the recipient of a job that carries the user itself', function () {
    $user = User::factory()->create();

    throughJobMiddleware(new SubscribeToMailingList($user));

    expect(reportedUserId())->toBe((string) $user->id);
});
