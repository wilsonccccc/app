<?php

use App\Models\Account;

it('exposes each account profile url on the channel roster', function () {
    $account = Account::factory()->x()->create(['handler' => 'acmekitchen']);
    Account::factory()->linkedin()->for($account->space)->create();

    $this->actingAs($account->space->user)
        ->withCookie('space_id', (string) $account->space_id)
        ->get('/posts?panel=settings&settings=accounts')
        ->assertInertia(fn ($page) => $page
            ->where('settings_panel.props.accounts.data.0.profile_url', 'https://x.com/acmekitchen')
            ->where('settings_panel.props.accounts.data.1.profile_url', null)
        );
});
