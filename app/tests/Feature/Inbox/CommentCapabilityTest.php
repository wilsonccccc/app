<?php

use App\Services\Comments\CommentManager;

it('gates comment support by driver capability', function () {
    $manager = app(CommentManager::class);

    expect($manager->supportsComments('threads'))->toBeTrue()
        ->and($manager->supportsComments('instagram'))->toBeTrue()
        ->and($manager->supportsComments('facebook'))->toBeTrue()
        ->and($manager->supportsComments('tiktok'))->toBeFalse()
        ->and($manager->supported())->toBe(['threads', 'instagram', 'facebook']);
});

it('throws for an unsupported comment driver', function () {
    app(CommentManager::class)->driver('tiktok');
})->throws(InvalidArgumentException::class);
