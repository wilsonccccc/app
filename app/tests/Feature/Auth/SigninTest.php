<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('renders the sign-in Inertia page on initial and client visits', function () {
    $response = $this->get('/signin')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/signin'));

    $this->get('/signin', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $response->viewData('page')['version'],
    ])->assertOk()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'auth/signin');
});

it('authenticates a user with valid credentials', function () {
    $user = User::factory()->create();

    $this->post('/signin', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect('/posts');

    $this->assertAuthenticatedAs($user);
});

it('authenticates with a mixed-case email', function () {
    $user = User::factory()->create(['email' => 'jane@example.com']);

    $this->post('/signin', [
        'email' => 'Jane@Example.com',
        'password' => 'password',
    ])->assertRedirect('/posts');

    $this->assertAuthenticatedAs($user);
});

it('fails with invalid credentials', function () {
    $user = User::factory()->create();

    $this->from('/signin')->post('/signin', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertRedirect('/signin')->assertSessionHasErrors('email');

    $this->get('/signin')->assertInertia(fn (Assert $page) => $page
        ->component('auth/signin')
        ->has('errors.email')
    );

    $this->assertGuest();
});

it('returns a signed-in user to their intended destination', function () {
    $user = User::factory()->create();

    $this->withSession(['url.intended' => '/invitations/test-token'])
        ->post('/signin', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/invitations/test-token');

    $this->assertAuthenticatedAs($user);
});

it('redirects authenticated users away from sign-in', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/signin')
        ->assertRedirect('/posts');
});
