<?php

use App\Enums\MediaType;
use App\Models\Media;
use App\Services\Media\MediaLimits;
use Illuminate\Validation\ValidationException;

function limitedMedia(array $attributes = []): Media
{
    return new Media([
        'type' => MediaType::Image,
        'mime' => 'image/jpeg',
        'name' => null,
        'width' => 1080,
        'height' => 1080,
        'size' => 1024,
        ...$attributes,
    ]);
}

it('passes an asset within every limit', function () {
    expect(app(MediaLimits::class)->violation(limitedMedia()))->toBeNull();
});

it('names the file it is complaining about', function () {
    $violation = app(MediaLimits::class)->violation(
        limitedMedia(['name' => 'sunset.jpg', 'width' => 9000, 'height' => 8000]),
    );

    expect($violation)->toBe(
        'sunset.jpg is 9000×8000px (72MP), which is more than we can process; the maximum is 60MP. Resize it before uploading.',
    );
});

/**
 * Every network scales an oversized image rather than refusing it — Meta says
 * so outright, and LinkedIn's own pixel ceiling is met by a resize in
 * `media.publish` — so a big export only becomes a problem once it passes what
 * we can decode to do the resizing with.
 */
it('passes an image far wider than any network displays', function () {
    expect(app(MediaLimits::class)->violation(limitedMedia(['width' => 4283, 'height' => 6425])))
        ->toBeNull();
});

/**
 * The photo this ceiling used to refuse. 36.2 MP was LinkedIn's number rather
 * than ours, and it turned one network's rule into a refusal at upload for the
 * most ordinary file a phone produces.
 */
it('passes the picture an iPhone takes', function () {
    expect(app(MediaLimits::class)->violation(limitedMedia(['width' => 6048, 'height' => 8064])))
        ->toBeNull();
});

/** Video gets no such courtesy: Threads documents a hard 1920 width. */
it('rejects a video wider than the limit', function () {
    $media = limitedMedia([
        'type' => MediaType::Video,
        'mime' => 'video/mp4',
        'width' => 3840,
        'height' => 2160,
    ]);

    expect(app(MediaLimits::class)->violation($media))->toBe(
        'This video is 3840px wide; the maximum is 1920px. Export it narrower and upload it again.',
    );
});

/**
 * The ordinary vertical video: 1920 tall, and no network minds. Capping height
 * would have refused the single most common thing anyone uploads.
 */
it('passes a vertical video taller than the width limit', function () {
    $media = limitedMedia([
        'type' => MediaType::Video,
        'mime' => 'video/mp4',
        'width' => 1080,
        'height' => 2340,
    ]);

    expect(app(MediaLimits::class)->violation($media))->toBeNull();
});

it('rejects an oversized image', function () {
    config(['media.limits.image.max_bytes' => 1024]);

    expect(app(MediaLimits::class)->violation(limitedMedia(['size' => 2048])))
        ->toContain('the maximum is');
});

it('rejects an image it could not measure', function () {
    expect(app(MediaLimits::class)->violation(limitedMedia(['width' => 0, 'height' => 0])))
        ->toContain('could not be read as an image');
});

/**
 * Containers vary far more than image headers do and the probe is deliberately
 * partial, so an unmeasured video is let through rather than blocking one that
 * would have published fine.
 */
it('lets an unmeasured video through', function () {
    $media = limitedMedia(['type' => MediaType::Video, 'mime' => 'video/mp4', 'width' => 0, 'height' => 0]);

    expect(app(MediaLimits::class)->violation($media))->toBeNull();
});

it('rejects a video running longer than the limit', function () {
    config(['media.limits.video.max_duration' => 60]);

    $media = limitedMedia([
        'type' => MediaType::Video,
        'mime' => 'video/mp4',
        'metadata' => ['duration' => 90.0],
    ]);

    expect(app(MediaLimits::class)->violation($media))->toContain('runs 90s; the maximum is 60s');
});

it('rejects a file type the platforms do not take', function () {
    expect(app(MediaLimits::class)->violation(limitedMedia(['mime' => 'image/gif'])))->toBe(
        'This image is a image/gif file, which the platforms do not accept. Use JPEG, PNG, WebP or MP4.',
    );

    expect(app(MediaLimits::class)->violation(limitedMedia(['mime' => 'application/pdf'])))
        ->toContain('application/pdf');
});

/**
 * Imported analytics media arrives with no type at all, which is not the same
 * thing as a type we refuse — and refusing it would have named nothing.
 */
it('ignores an asset whose type was never recorded', function () {
    expect(app(MediaLimits::class)->violation(limitedMedia(['mime' => null])))->toBeNull();
    expect(app(MediaLimits::class)->violation(limitedMedia(['mime' => ''])))->toBeNull();
});

/** Imported analytics media was never ours to measure, so it is never judged. */
it('ignores an asset that was never measured', function () {
    $media = limitedMedia(['width' => null, 'height' => null, 'size' => null]);

    expect(app(MediaLimits::class)->violation($media))->toBeNull();
});

/**
 * The judgement is read from the config every time it is made, so it moves when
 * the config moves and not when the payload the composer is handed changes
 * shape. One instance is asked twice on purpose: nothing is cached from the
 * first answer either.
 */
it('judges against the configured numbers rather than a shared payload', function () {
    $limits = app(MediaLimits::class);
    $image = limitedMedia(['width' => 2000, 'height' => 2000]);

    config(['media.limits.image.max_pixels' => 1_000_000]);

    expect($limits->violation($image))->toBe(
        'This image is 2000×2000px (4MP), which is more than we can process; the maximum is 1MP. Resize it before uploading.',
    );

    config(['media.limits.image.max_pixels' => 16_000_000]);

    expect($limits->violation($image))->toBeNull();

    config(['media.limits.video.max_width' => 1280]);

    $video = limitedMedia(['type' => MediaType::Video, 'mime' => 'video/mp4', 'width' => 1920, 'height' => 1080]);

    expect($limits->violation($video))->toBe(
        'This video is 1920px wide; the maximum is 1280px. Export it narrower and upload it again.',
    );
});

/**
 * What the client is handed is a contract of its own: the same keys in the same
 * order, the mimes a plain list, and every number the type its rule is stated
 * in — whole for the ceilings, fractional for the shape bounds, which 4:5 and
 * 1.91:1 cannot survive being cast to.
 */
it('shares the configured limits with the client', function () {
    expect(app(MediaLimits::class)->toArray())->toBe([
        'mimes' => array_values((array) config('media.limits.mimes')),
        'upload' => [
            'image' => (int) config('media.limits.upload.image'),
            'video' => (int) config('media.limits.upload.video'),
        ],
        'image' => [
            'max_bytes' => (int) config('media.limits.image.max_bytes'),
            'max_pixels' => (int) config('media.limits.image.max_pixels'),
        ],
        'video' => [
            'max_bytes' => (int) config('media.limits.video.max_bytes'),
            'max_width' => (int) config('media.limits.video.max_width'),
            'max_duration' => (int) config('media.limits.video.max_duration'),
        ],
        'video_overrides' => ['youtube' => ['max_duration' => 180]],
        'image_shapes' => ['instagram' => ['min_aspect' => 0.8, 'max_aspect' => 1.91]],
    ]);
});

/**
 * The globals are the strictest common denominator, so a network that takes
 * more has to be asked by name or its users are refused on X's behalf.
 */
it('raises the video ceiling for a network that documents a longer one', function () {
    $short = limitedMedia([
        'type' => MediaType::Video,
        'mime' => 'video/mp4',
        'name' => 'short.mp4',
        'width' => 1080,
        'height' => 1920,
        'metadata' => ['duration' => 170.0],
    ]);

    expect(app(MediaLimits::class)->violation($short, 'youtube'))->toBeNull()
        ->and(app(MediaLimits::class)->violation($short, 'x'))
        ->toBe('short.mp4 runs 170s; the maximum is 140s. Trim it and upload it again.')
        ->and(app(MediaLimits::class)->violation($short))
        ->toBe('short.mp4 runs 170s; the maximum is 140s. Trim it and upload it again.');
});

it('still holds a youtube video to the limits nobody raised', function () {
    $tooWide = limitedMedia([
        'type' => MediaType::Video,
        'mime' => 'video/mp4',
        'name' => 'wide.mp4',
        'width' => 3840,
        'height' => 2160,
        'metadata' => ['duration' => 20.0],
    ]);

    expect(app(MediaLimits::class)->violation($tooWide, 'youtube'))->not->toBeNull();
});

it('throws on the first asset that cannot be published', function () {
    expect(fn () => app(MediaLimits::class)->assert([
        limitedMedia(),
        limitedMedia(['name' => 'huge.jpg', 'width' => 9000, 'height' => 9000]),
    ]))->toThrow(ValidationException::class, 'huge.jpg');
});

it('refuses an image taller than the network takes', function () {
    $portrait = limitedMedia(['name' => 'portrait.jpg', 'width' => 1080, 'height' => 1620]);

    expect(app(MediaLimits::class)->shapeViolation($portrait, 'instagram'))->toBe(
        'portrait.jpg is 1080×1620px (0.67:1), which Instagram does not accept: it takes between 0.8:1 and 1.91:1. Crop it and upload it again.',
    );
});

it('refuses an image wider than the network takes', function () {
    $pano = limitedMedia(['name' => 'pano.jpg', 'width' => 3000, 'height' => 1000]);

    expect(app(MediaLimits::class)->shapeViolation($pano, 'instagram'))
        ->toContain('pano.jpg is 3000×1000px (3:1)');
});

/** Both bounds are inclusive, and 4:5 is the shape the guidance itself names. */
it('passes an image sitting exactly on a bound', function () {
    $limits = app(MediaLimits::class);

    expect($limits->shapeViolation(limitedMedia(['width' => 1080, 'height' => 1350]), 'instagram'))
        ->toBeNull()
        ->and($limits->shapeViolation(limitedMedia(['width' => 1910, 'height' => 1000]), 'instagram'))
        ->toBeNull();
});

/**
 * The point of keeping this off {@see MediaLimits::violation()}: the same file
 * is fanned out to every selected account, so a portrait photo refused by
 * Instagram must still save, and still publish everywhere else.
 */
it('leaves the shape alone for a network that states no bounds', function () {
    $portrait = limitedMedia(['name' => 'portrait.jpg', 'width' => 1080, 'height' => 1620]);
    $limits = app(MediaLimits::class);

    expect($limits->shapeViolation($portrait, 'linkedin'))->toBeNull()
        ->and($limits->shapeViolation($portrait))->toBeNull()
        ->and($limits->violation($portrait, 'instagram'))->toBeNull();
});

/**
 * Meta documents the rejection for images alone, and a 9:16 reel — 0.5625, far
 * under the floor — is the most ordinary thing Instagram takes.
 */
it('leaves a vertical video alone', function () {
    $reel = limitedMedia([
        'type' => MediaType::Video,
        'mime' => 'video/mp4',
        'name' => 'reel.mp4',
        'width' => 1080,
        'height' => 1920,
        'metadata' => ['duration' => 20.0],
    ]);

    expect(app(MediaLimits::class)->shapeViolation($reel, 'instagram'))->toBeNull();
});

/** Judging an unmeasured asset on a ratio of nothing would refuse it on a guess. */
it('leaves an unmeasured image alone', function () {
    $limits = app(MediaLimits::class);

    expect($limits->shapeViolation(limitedMedia(['width' => null, 'height' => null]), 'instagram'))
        ->toBeNull()
        ->and($limits->shapeViolation(limitedMedia(['width' => 0, 'height' => 0]), 'instagram'))
        ->toBeNull();
});

it('shares the shape rules with the composer', function () {
    expect(app(MediaLimits::class)->toArray()['image_shapes'])
        ->toBe(['instagram' => ['min_aspect' => 0.8, 'max_aspect' => 1.91]]);
});
