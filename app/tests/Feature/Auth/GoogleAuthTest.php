<?php

use App\Mail\Internal\NewUserSignup;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

it('redirects to google', function () {
    Socialite::fake('google');

    $this->get('/auth/google/redirect')->assertRedirect();
});

it('creates a new user on first google login', function () {
    Socialite::fake('google', (new SocialiteUser)->map([
        'id' => 'google-123',
        'name' => 'John Doe',
        'email' => 'john@example.com',
    ]));

    $this->get('/auth/google/callback')
        ->assertRedirect('/paywall');

    $this->assertAuthenticated();
    $this->assertDatabaseHas('users', [
        'email' => 'john@example.com',
        'google_id' => 'google-123',
        'name' => 'John Doe',
    ]);
    $this->assertDatabaseHas('spaces', [
        'user_id' => User::where('email', 'john@example.com')->first()->id,
        'name' => 'Personal Space',
    ]);

    expect(User::where('email', 'john@example.com')->first()->hasVerifiedEmail())->toBeTrue();
});

it('normalizes the email returned by google', function () {
    Socialite::fake('google', (new SocialiteUser)->map([
        'id' => 'google-mixed-case',
        'name' => 'Jane Doe',
        'email' => 'Jane.Doe@Example.com',
    ]));

    $this->get('/auth/google/callback')->assertRedirect('/paywall');

    $this->assertDatabaseHas('users', [
        'email' => 'jane.doe@example.com',
        'google_id' => 'google-mixed-case',
    ]);
});

it('bounds long Google profile and organization names by characters', function () {
    Socialite::fake('google', (new SocialiteUser)->map([
        'id' => 'google-long-name',
        'name' => str_repeat('界', 300),
        'email' => 'long-google@example.com',
    ]));

    $this->get('/auth/google/callback')->assertRedirect('/paywall');

    $user = User::query()->where('email', 'long-google@example.com')->sole();
    $organization = $user->organizations()->sole();

    expect($user->name)->toBe(str_repeat('界', 255))
        ->and(mb_strlen($organization->name))->toBe(255)
        ->and($organization->name)->toEndWith("'s Organization")
        ->and($user->spaces()->sole()->organization_id)->toBe($organization->id);
});

it('rolls back a Google signup when workspace creation fails', function () {
    Mail::fake();
    config(['mail.admin_emails' => ['admin@example.com']]);
    Socialite::fake('google', (new SocialiteUser)->map([
        'id' => 'google-rollback',
        'name' => 'Rollback User',
        'email' => 'rollback-google@example.com',
    ]));
    Event::listen('eloquent.creating: '.Space::class, function (): void {
        throw new RuntimeException('Workspace unavailable');
    });
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/auth/google/callback'))
        ->toThrow(RuntimeException::class, 'Workspace unavailable');

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['google_id' => 'google-rollback']);
    $this->assertDatabaseCount('organizations', 0);
    $this->assertDatabaseCount('spaces', 0);
    $this->assertDatabaseCount('personal_access_tokens', 0);
    Mail::assertNothingOutgoing();
});

it('rejects a google response without an email', function () {
    Socialite::fake('google', (new SocialiteUser)->map([
        'id' => 'google-no-email',
        'name' => 'No Email',
    ]));

    $this->get('/auth/google/callback')
        ->assertRedirect('/signin')
        ->assertSessionHas('error', 'Google did not provide an email address. Please try another sign-in method.');

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['google_id' => 'google-no-email']);
});

it('logs in existing user by google_id', function () {
    $user = User::factory()->google()->create([
        'email' => 'john@example.com',
        'google_id' => 'google-123',
    ]);

    Socialite::fake('google', (new SocialiteUser)->map([
        'id' => 'google-123',
        'name' => 'John Doe',
        'email' => 'john@example.com',
    ]));

    $this->get('/auth/google/callback')
        ->assertRedirect('/posts');

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_activity_at)->not->toBeNull();
});

it('links google to existing email/password user', function () {
    $user = User::factory()->create([
        'email' => 'john@example.com',
    ]);

    Socialite::fake('google', (new SocialiteUser)->map([
        'id' => 'google-456',
        'name' => 'John Doe',
        'email' => 'John@Example.com',
    ]));

    $this->get('/auth/google/callback')
        ->assertRedirect('/posts');

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->google_id)->toBe('google-456');
});

it('marks email verified when linking google to an unverified user', function () {
    $user = User::factory()->unverified()->create([
        'email' => 'john@example.com',
    ]);

    Socialite::fake('google', (new SocialiteUser)->map([
        'id' => 'google-456',
        'name' => 'John Doe',
        'email' => 'john@example.com',
    ]));

    $this->get('/auth/google/callback')
        ->assertRedirect('/posts');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('blocks authenticated users from google auth routes', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/auth/google/redirect')
        ->assertRedirect();
});

it('sends admin notification email on google signup', function () {
    Mail::fake();
    config(['mail.admin_emails' => ['admin@example.com']]);

    Socialite::fake('google', (new SocialiteUser)->map([
        'id' => 'google-789',
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
    ]));

    $this->get('/auth/google/callback');

    Mail::assertQueued(NewUserSignup::class, function (NewUserSignup $mail) {
        return $mail->hasTo('admin@example.com')
            && $mail->user->email === 'jane@example.com'
            && $mail->method === 'google';
    });
});

it('strips every credential from an unverified account when google claims its email', function () {
    $user = User::factory()->unverified()->create([
        'email' => 'victim@example.com',
        'password' => 'attacker-password',
    ]);
    $oldKey = $user->primaryApiToken()->secret;
    $user->createToken('cli');

    Socialite::fake('google', (new SocialiteUser)->setRaw(['email_verified' => true])->map([
        'id' => 'google-victim',
        'name' => 'Victim',
        'email' => 'victim@example.com',
    ]));

    $this->get('/auth/google/callback')->assertRedirect('/posts');

    $this->assertAuthenticatedAs($user);

    $fresh = $user->fresh();
    expect($fresh->password)->toBeNull()
        ->and($fresh->google_id)->toBe('google-victim')
        ->and($fresh->hasVerifiedEmail())->toBeTrue()
        ->and($fresh->tokens()->count())->toBe(1)
        ->and($fresh->primaryApiToken()->secret)->not->toBe($oldKey);

    auth()->logout();

    $this->post('/signin', ['email' => 'victim@example.com', 'password' => 'attacker-password']);
    $this->assertGuest();
});

it('keeps the password of a verified account when linking google', function () {
    $user = User::factory()->create([
        'email' => 'john@example.com',
        'password' => 'own-password',
    ]);
    $key = $user->primaryApiToken()->secret;

    Socialite::fake('google', (new SocialiteUser)->map([
        'id' => 'google-john',
        'name' => 'John',
        'email' => 'john@example.com',
    ]));

    $this->get('/auth/google/callback')->assertRedirect('/posts');

    $fresh = $user->fresh();
    expect($fresh->password)->not->toBeNull()
        ->and($fresh->primaryApiToken()->secret)->toBe($key);
});

it('refuses a google email that google has not verified', function () {
    $user = User::factory()->unverified()->create(['email' => 'victim@example.com']);

    Socialite::fake('google', (new SocialiteUser)->setRaw(['email_verified' => false])->map([
        'id' => 'google-unverified',
        'name' => 'Someone',
        'email' => 'victim@example.com',
    ]));

    $this->get('/auth/google/callback')
        ->assertRedirect('/signin')
        ->assertSessionHas('error');

    $this->assertGuest();
    expect($user->fresh()->google_id)->toBeNull();
    $this->assertDatabaseMissing('users', ['google_id' => 'google-unverified']);
});
