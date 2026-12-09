<?php

use App\Models\Slot;
use App\Models\Space;
use App\Models\Webhook;

it('loads posting times into settings without leaving the current page', function () {
    $space = Space::factory()->create();
    Slot::factory()->for($space)->create(['day_of_week' => 1, 'time' => '09:00']);

    $this->actingAs($space->user)
        ->get('/posts?panel=settings&settings=posting-times')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->where('settings_panel.section', 'posting-times')
            ->where('settings_panel.props.space.id', $space->id)
            ->has('settings_panel.props.slots.data', 1)
        );
});

it('loads api tokens into settings without leaving the current page', function () {
    $space = Space::factory()->create();
    $space->user->createToken('Settings agent');

    $this->actingAs($space->user)
        ->get('/posts?panel=settings&settings=api')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->where('settings_panel.section', 'api')
            ->has('settings_panel.props.apiKey.masked')
            ->where('settings_panel.props.apiUrl', url('/api'))
            ->where('settings_panel.props.tokens.0.name', 'Settings agent')
        );
});

/** The split section, off the same payload: MCP and the CLI instead of REST. */
it('loads the agent setup into settings without leaving the current page', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->get('/posts?panel=settings&settings=ai-agents')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->where('settings_panel.section', 'ai-agents')
            ->has('settings_panel.props.apiKey.masked')
            ->where('settings_panel.props.mcpUrl', url('/mcp/social-media'))
        );
});

it('loads webhooks into settings without leaving the current page', function () {
    $space = Space::factory()->create();
    Webhook::factory()->for($space)->create(['url' => 'https://example.com/hook']);

    $this->actingAs($space->user)
        ->get('/posts?panel=settings&settings=webhooks')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->where('settings_panel.section', 'webhooks')
            ->where('settings_panel.props.space.id', $space->id)
            ->where('settings_panel.props.webhooks.data.0.url', 'https://example.com/hook')
        );
});

/** The General section was retired; its timezone lives in organization settings. */
it('opens accounts for the retired general section or no section at all', function (string $query) {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->get("/posts?panel=settings{$query}")
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->where('settings_panel.section', 'accounts'));
})->with(['&settings=general', '']);
