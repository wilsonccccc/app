<?php

use App\Models\BioBlock;
use App\Models\BioPage;

const BIO_DOMAIN = 'https://zilfu.app';

it('shows an enabled bio page', function () {
    $bioPage = BioPage::factory()->create([
        'slug' => 'public-test',
        'title' => 'My Page',
        'is_enabled' => true,
    ]);

    $this->get(BIO_DOMAIN.'/u/public-test')
        ->assertOk()
        ->assertSee('My Page');
});

it('returns 404 for disabled bio page', function () {
    BioPage::factory()->disabled()->create(['slug' => 'disabled-page']);

    $this->get(BIO_DOMAIN.'/u/disabled-page')
        ->assertNotFound();
});

it('returns 404 for non-existent slug', function () {
    $this->get(BIO_DOMAIN.'/u/does-not-exist')
        ->assertNotFound();
});

it('includes og meta tags', function () {
    BioPage::factory()->create([
        'slug' => 'og-test',
        'title' => 'OG Title',
        'description' => 'OG Description',
        'is_enabled' => true,
    ]);

    $this->get(BIO_DOMAIN.'/u/og-test')
        ->assertOk()
        ->assertSee('og:title', false)
        ->assertSee('OG Title', false)
        ->assertSee('og:description', false)
        ->assertSee('OG Description', false);
});

it('only renders visible blocks', function () {
    $bioPage = BioPage::factory()->create([
        'slug' => 'visibility-test',
        'is_enabled' => true,
    ]);

    BioBlock::factory()->link('Visible Link', 'https://visible.com')->for($bioPage)->create(['is_visible' => true]);
    BioBlock::factory()->link('Hidden Link', 'https://hidden.com')->for($bioPage)->create(['is_visible' => false]);

    $this->get(BIO_DOMAIN.'/u/visibility-test')
        ->assertOk()
        ->assertSee('Visible Link')
        ->assertDontSee('Hidden Link');
});

it('renders blocks in sort order', function () {
    $bioPage = BioPage::factory()->create([
        'slug' => 'order-test',
        'is_enabled' => true,
    ]);

    BioBlock::factory()->link('Second', 'https://b.com')->for($bioPage)->create(['sort_order' => 1]);
    BioBlock::factory()->link('First', 'https://a.com')->for($bioPage)->create(['sort_order' => 0]);

    $response = $this->get(BIO_DOMAIN.'/u/order-test')->assertOk();
    $content = $response->getContent();

    $firstPos = strpos($content, 'First');
    $secondPos = strpos($content, 'Second');
    expect($firstPos)->toBeLessThan($secondPos);
});

it('applies theme preset colors as inline css variables', function () {
    BioPage::factory()->create([
        'slug' => 'theme-test',
        'theme' => 'neon',
        'is_enabled' => true,
    ]);

    $this->get(BIO_DOMAIN.'/u/theme-test')
        ->assertOk()
        ->assertSee('--bio-bg: #050a08', false)
        ->assertSee('--bio-btn-text: #34d97e', false)
        ->assertSee('--bio-btn-radius: 9999px', false);
});

it('applies custom settings over the theme preset', function () {
    BioPage::factory()->create([
        'slug' => 'custom-test',
        'theme' => 'minimal',
        'settings' => [
            'colors' => ['bg' => '#123456', 'text' => '#ffffff', 'btn_bg' => '#654321', 'btn_text' => '#ffffff', 'btn_border' => null],
            'btn_radius' => 'pill',
            'font' => 'montserrat',
        ],
        'is_enabled' => true,
    ]);

    $this->get(BIO_DOMAIN.'/u/custom-test')
        ->assertOk()
        ->assertSee('--bio-bg: #123456', false)
        ->assertSee('--bio-btn-radius: 9999px', false)
        ->assertSee('--bio-btn-border: none', false)
        ->assertSee('fonts.bunny.net/css?family=montserrat', false);
});

it('loads the theme preset font when no custom settings exist', function () {
    BioPage::factory()->create([
        'slug' => 'font-test',
        'theme' => 'classic',
        'is_enabled' => true,
    ]);

    $this->get(BIO_DOMAIN.'/u/font-test')
        ->assertOk()
        ->assertSee('fonts.bunny.net/css?family=libre-baskerville', false);
});

it('renders image blocks', function () {
    $bioPage = BioPage::factory()->create([
        'slug' => 'image-test',
        'is_enabled' => true,
    ]);

    BioBlock::factory()
        ->image("bio-blocks/{$bioPage->space_id}/photo-abc.jpg", 'My product shot')
        ->for($bioPage)
        ->create();

    $this->get(BIO_DOMAIN.'/u/image-test')
        ->assertOk()
        ->assertSee('photo-abc.jpg')
        ->assertSee('My product shot');
});

it('renders embed blocks with a whitelisted iframe src', function () {
    $bioPage = BioPage::factory()->create([
        'slug' => 'embed-test',
        'is_enabled' => true,
    ]);

    BioBlock::factory()
        ->embed('https://www.youtube.com/watch?v=dQw4w9WgXcQ')
        ->for($bioPage)
        ->create();

    $this->get(BIO_DOMAIN.'/u/embed-test')
        ->assertOk()
        ->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
        ->assertDontSee('youtube.com/watch', false);
});

it('skips embed blocks whose url no longer parses', function () {
    $bioPage = BioPage::factory()->create([
        'slug' => 'bad-embed-test',
        'is_enabled' => true,
    ]);

    BioBlock::factory()
        ->embed('https://example.com/video/123')
        ->for($bioPage)
        ->create();

    $this->get(BIO_DOMAIN.'/u/bad-embed-test')
        ->assertOk()
        ->assertDontSee('<iframe', false)
        ->assertDontSee('example.com/video', false);
});

it('renders social icons above other blocks regardless of sort order', function () {
    $bioPage = BioPage::factory()->create([
        'slug' => 'social-order-test',
        'is_enabled' => true,
    ]);

    BioBlock::factory()->link('First Link', 'https://a.com')->for($bioPage)->create(['sort_order' => 0]);
    BioBlock::factory()->socialIcons()->for($bioPage)->create(['sort_order' => 5]);

    $content = $this->get(BIO_DOMAIN.'/u/social-order-test')->assertOk()->getContent();

    expect(strpos($content, 'bio-social-icons'))->toBeLessThan(strpos($content, 'First Link'));
});

it('renders the X icon for both the canonical x id and the legacy twitter id', function () {
    $bioPage = BioPage::factory()->create([
        'slug' => 'x-icon-test',
        'is_enabled' => true,
    ]);

    BioBlock::factory()->socialIcons([
        ['platform' => 'x', 'url' => 'https://x.com/canonical', 'account_id' => null],
        ['platform' => 'twitter', 'url' => 'https://x.com/legacy', 'account_id' => null],
    ])->for($bioPage)->create();

    $content = $this->get(BIO_DOMAIN.'/u/x-icon-test')->assertOk()->getContent();

    expect(substr_count($content, 'M18.244 2.25'))->toBe(2)
        ->and($content)->not->toContain('<circle cx="12" cy="12" r="10"/>');
});

it('renders header blocks with their size class', function () {
    $bioPage = BioPage::factory()->create([
        'slug' => 'header-size-test',
        'is_enabled' => true,
    ]);

    BioBlock::factory()->header('Big Title', 'h1')->for($bioPage)->create(['sort_order' => 0]);
    BioBlock::factory()->header('Small Title', 'h3')->for($bioPage)->create(['sort_order' => 1]);

    $this->get(BIO_DOMAIN.'/u/header-size-test')
        ->assertOk()
        ->assertSee('bio-header bio-header--h1', false)
        ->assertSee('bio-header bio-header--h3', false);
});

it('shows the powered by footer', function () {
    BioPage::factory()->create([
        'slug' => 'footer-test',
        'is_enabled' => true,
    ]);

    $this->get(BIO_DOMAIN.'/u/footer-test')
        ->assertOk()
        ->assertSee('zilfu.app');
});
