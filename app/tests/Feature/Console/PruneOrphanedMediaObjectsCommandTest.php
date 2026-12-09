<?php

use App\Models\Media;
use App\Services\Media\PublishMediaPreparer;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');
});

/**
 * The fake disk is local, so an object's age is its file mtime and can be set.
 * Everything written by a test is new, which is what the floors are there to
 * spare — so anything a test wants collected has to be aged first.
 */
function aged(string $path, int $days): string
{
    Storage::disk('s3')->put($path, 'x');
    touch(Storage::disk('s3')->path($path), now()->subDays($days)->getTimestamp());

    return $path;
}

function storedRow(string $path): Media
{
    return Media::factory()->create(['path' => $path, 'disk' => 's3']);
}

/**
 * Push a row's `updated_at` past the floor. Not through the model: the column
 * is not fillable, and saving would stamp it back to now.
 */
function settled(Media $media): Media
{
    Media::query()->whereKey($media->id)->update(['updated_at' => now()->subWeek()]);

    return $media;
}

it('deletes an original no row points at, and keeps the ones that are pointed at', function () {
    $kept = storedRow('media/kept.jpg')->path;
    aged($kept, 90);
    $orphan = aged('media/orphan.jpg', 90);

    $this->artisan('media:prune-objects')->assertSuccessful();

    Storage::disk('s3')->assertExists($kept);
    Storage::disk('s3')->assertMissing($orphan);
});

/**
 * The lookup runs the other way round from the snapshot sweeps: a derivative
 * directory is a hash of the object's path, not an id to match a row against,
 * so the keep-set is built from the rows and the disk is checked against it.
 */
it('deletes the copies made from an object nothing points at any more', function () {
    $live = storedRow('media/live.jpg');
    $keptCopy = aged(PublishMediaPreparer::derivativeDirectory($live).'/abc1234567.jpg', 30);

    $gone = new Media(['path' => 'media/deleted.jpg']);
    $orphanedCopy = aged(PublishMediaPreparer::derivativeDirectory($gone).'/abc1234567.jpg', 30);

    $this->artisan('media:prune-objects')->assertSuccessful();

    Storage::disk('s3')->assertExists($keptCopy);
    Storage::disk('s3')->assertMissing($orphanedCopy);
});

/**
 * A derivative is written and read minutes apart inside one publish run. A
 * sweep that took a fresh one would 404 a post already holding its URL.
 */
it('leaves a copy young enough to belong to a publish in flight', function () {
    $gone = new Media(['path' => 'media/deleted.jpg']);
    $fresh = aged(PublishMediaPreparer::derivativeDirectory($gone).'/abc1234567.jpg', 0);

    $this->artisan('media:prune-objects')->assertSuccessful();

    Storage::disk('s3')->assertExists($fresh);
});

/**
 * Ingest moves the object to `media/`, so nothing under `uploads/` is ever
 * referenced — but a composer left open still holds its signed upload, and
 * saving that draft days later has to find the file where it was put.
 */
it('deletes a stale upload and leaves a recent one for the draft that may still save it', function () {
    $stale = aged('uploads/1/stale.jpg', 30);
    $recent = aged('uploads/1/recent.jpg', 2);

    $this->artisan('media:prune-objects')->assertSuccessful();

    Storage::disk('s3')->assertMissing($stale);
    Storage::disk('s3')->assertExists($recent);
});

it('sweeps imported objects on the same terms as uploaded ones', function () {
    $kept = storedRow('imports/kept.jpg')->path;
    aged($kept, 90);
    $orphan = aged('imports/orphan.jpg', 90);

    $this->artisan('media:prune-objects')->assertSuccessful();

    Storage::disk('s3')->assertExists($kept);
    Storage::disk('s3')->assertMissing($orphan);
});

/**
 * An original outlives its rows by a month, because this is the one prefix
 * where being wrong costs an asset rather than a copy that can be made again.
 */
it('leaves an unreferenced original alone until it is a month old', function () {
    $recent = aged('media/recent.jpg', 10);

    $this->artisan('media:prune-objects')->assertSuccessful();

    Storage::disk('s3')->assertExists($recent);
});

/**
 * The bucket also holds bio page and account assets, described by no media row
 * at all. A sweep that walked the bucket rather than the media prefixes would
 * take every one of them.
 */
it('does not touch the prefixes other models own', function () {
    $others = [
        aged('avatars/'.fake()->uuid().'.jpg', 400),
        aged('bio-blocks/1/'.fake()->uuid().'.jpg', 400),
        aged('logos/'.fake()->uuid().'.png', 400),
        aged('images/'.fake()->uuid().'.jpg', 400),
    ];

    $this->artisan('media:prune-objects')->assertSuccessful();

    foreach ($others as $path) {
        Storage::disk('s3')->assertExists($path);
    }
});

it('deletes nothing on a dry run, and says what it would have taken', function () {
    $orphan = aged('media/orphan.jpg', 90);

    $this->artisan('media:prune-objects', ['--dry-run' => true])
        ->expectsOutputToContain('Would prune 1 orphaned object(s)')
        ->assertSuccessful();

    Storage::disk('s3')->assertExists($orphan);
});

/**
 * The backlog `Api\PostController::update` stranded before it learned to clean
 * up after itself. Both halves in one run: the row goes because nothing can
 * reach it, and the object goes because the row is no longer there to account
 * for it.
 */
it('deletes an unreachable row and collects what it was holding', function () {
    $path = aged('media/stranded.jpg', 90);
    $stranded = settled(storedRow($path));
    $copy = aged(PublishMediaPreparer::derivativeDirectory($stranded).'/abc1234567.jpg', 30);

    $this->artisan('media:prune-objects')->assertSuccessful();

    expect(Media::find($stranded->id))->toBeNull();
    Storage::disk('s3')->assertMissing($path);
    Storage::disk('s3')->assertMissing($copy);
});

/**
 * A row detached moments ago may be on its way to another post, and one being
 * filed right now has no `post_id` yet either. Neither is a leak, and the
 * object underneath both is still worth keeping.
 */
it('leaves a row that has only just come loose', function () {
    $path = aged('media/in-flight.jpg', 90);
    $row = storedRow($path);

    $this->artisan('media:prune-objects')->assertSuccessful();

    expect(Media::find($row->id))->not->toBeNull();
    Storage::disk('s3')->assertExists($path);
});

/**
 * A library asset is reachable by definition — it is what the library lists.
 */
it('leaves a library row alone however old it is', function () {
    $space = App\Models\Space::factory()->create();
    $library = settled(Media::factory()->create([
        'path' => aged('media/library.jpg', 90),
        'space_id' => $space->id,
    ]));

    $this->artisan('media:prune-objects')->assertSuccessful();

    expect(Media::find($library->id))->not->toBeNull();
    Storage::disk('s3')->assertExists($library->path);
});
