<?php

use App\Jobs\SubscribeToMailingList;
use App\Mail\Internal\NewUserSignup;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

it('renders the sign-up Inertia page on initial and client visits', function () {
    $response = $this->get('/signup')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/signup'));

    $this->get('/signup', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $response->viewData('page')['version'],
    ])->assertOk()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'auth/signup');
});

it('creates a new user', function () {
    $this->post('/signup', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password123',
    ])->assertRedirect('/paywall');

    $this->assertAuthenticated();
    $this->assertDatabaseHas('users', ['email' => 'test@example.com', 'name' => 'Test User']);
    $this->assertDatabaseHas('spaces', ['user_id' => User::first()->id, 'name' => 'Personal Space']);
});

it('stores a new user email in lowercase', function () {
    $this->post('/signup', [
        'name' => 'Test User',
        'email' => 'New.User@Example.com',
        'password' => 'password123',
    ])->assertRedirect('/paywall');

    $this->assertDatabaseHas('users', ['email' => 'new.user@example.com']);
});

it('bounds the organization name without shortening a valid signup name', function (string $character) {
    $name = str_repeat($character, 255);

    $this->post('/signup', [
        'name' => $name,
        'email' => 'long-name@example.com',
        'password' => 'password123',
    ])->assertRedirect('/paywall');

    $user = User::query()->where('email', 'long-name@example.com')->sole();
    $organization = $user->organizations()->sole();

    expect($user->name)->toBe($name)
        ->and(mb_strlen($organization->name))->toBe(255)
        ->and($organization->name)->toEndWith("'s Organization")
        ->and($user->spaces()->sole()->organization_id)->toBe($organization->id);
})->with(['ASCII' => 'A', 'Unicode' => '界']);

it('rolls back the whole signup and its notifications when workspace creation fails', function () {
    Mail::fake();
    Queue::fake();
    config([
        'mail.admin_emails' => ['admin@example.com'],
        'services.resend.segment_id' => 'test-segment',
    ]);
    Event::listen('eloquent.creating: '.Space::class, function (): void {
        throw new RuntimeException('Workspace unavailable');
    });
    $this->withoutExceptionHandling();

    expect(fn () => $this->post('/signup', [
        'name' => 'Rollback User',
        'email' => 'rollback@example.com',
        'password' => 'password123',
    ]))->toThrow(RuntimeException::class, 'Workspace unavailable');

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'rollback@example.com']);
    $this->assertDatabaseCount('organizations', 0);
    $this->assertDatabaseCount('spaces', 0);
    $this->assertDatabaseCount('personal_access_tokens', 0);
    Mail::assertNothingOutgoing();
    Queue::assertNotPushed(SubscribeToMailingList::class);
});

it('fails with duplicate email', function () {
    User::factory()->create(['email' => 'test@example.com']);

    $this->from('/signup')->post('/signup', [
        'name' => 'Test User',
        'email' => 'Test@Example.com',
        'password' => 'password123',
    ])->assertRedirect('/signup')->assertSessionHasErrors('email');

    $this->get('/signup')->assertInertia(fn (Assert $page) => $page
        ->component('auth/signup')
        ->has('errors.email')
    );

    $this->assertGuest();
});

it('redirects authenticated users away from sign-up', function () {
    $this->actingAs(User::factory()->create())
        ->get('/signup')
        ->assertRedirect('/posts');
});

it('requires a name', function () {
    $this->post('/signup', [
        'email' => 'test@example.com',
        'password' => 'password123',
    ])->assertSessionHasErrors('name');

    $this->assertGuest();
});

it('fails with short password', function () {
    $this->post('/signup', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'short',
    ])->assertSessionHasErrors('password');

    $this->assertGuest();
});

it('sends admin notification email on signup', function () {
    Mail::fake();
    config(['mail.admin_emails' => ['admin@example.com']]);

    $this->post('/signup', [
        'name' => 'Test User',
        'email' => 'newuser@example.com',
        'password' => 'password123',
    ]);

    Mail::assertQueued(NewUserSignup::class, function (NewUserSignup $mail) {
        return $mail->hasTo('admin@example.com')
            && $mail->user->email === 'newuser@example.com'
            && $mail->method === 'email'
            && $mail->envelope()->subject === 'A new user just signed up!';
    });
});

it('does not send admin notification when admin emails not configured', function () {
    Mail::fake();
    config(['mail.admin_emails' => []]);

    $this->post('/signup', [
        'name' => 'Test User',
        'email' => 'newuser@example.com',
        'password' => 'password123',
    ]);

    Mail::assertNotQueued(NewUserSignup::class);
});
