<?php

namespace App\Console\Commands;

use App\Models\Media;
use App\Services\Media\PublishMediaPreparer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\StorageAttributes;

/**
 * Reclaims media objects that nothing points at any more.
 *
 * Rows and objects come apart on three routes, and none of them can be closed
 * where it happens. Deleting a post takes its media rows by database cascade,
 * which fires no model events, so no hook is left to delete the object. An
 * upload that never became a row was never anyone's to delete — it sits under
 * `uploads/` from the moment the browser PUTs it. And a derivative belongs to
 * an object rather than to a row, so the row that commissioned it can be long
 * gone while its siblings still publish out of the same directory.
 *
 * Which leaves a sweep: list what is on the disk, keep what a surviving row
 * accounts for, delete the rest once it is old enough to be sure.
 *
 * The prefixes are an allowlist, and deliberately: this bucket also holds
 * `avatars/`, `bio-blocks/`, `logos/` and `images/`, which belong to bio pages
 * and accounts and are described by no `media` row at all. A sweep that walked
 * the bucket instead of these three prefixes would delete every one of them.
 */
class PruneOrphanedMediaObjectsCommand extends Command
{
    protected $signature = 'media:prune-objects {--dry-run : Report what would go without deleting anything}';

    protected $description = 'Delete media objects on the storage disk that no media row accounts for';

    /**
     * A derivative is written and read minutes apart inside one publish run, so
     * a sweep landing between the two would 404 an in-flight post — worst on
     * LinkedIn, which reads the bytes back itself rather than being handed a
     * URL. A day is far more than that gap and far less than the cost of
     * keeping copies nobody will ask for again.
     */
    private const DERIVATIVE_DAYS = 1;

    /**
     * How long an object may sit between the browser PUT and the save that
     * ingests it. The upload session that fronts the MCP flow expires in an
     * hour, but a composer left open holds its signed upload for as long as the
     * tab does, so the floor is measured against an abandoned draft rather than
     * against the session.
     */
    private const UPLOAD_DAYS = 7;

    /**
     * The one prefix where a mistake costs an asset rather than a copy that can
     * be made again, so it gets the widest margin of the three.
     */
    private const ORIGINAL_DAYS = 30;

    /**
     * Long enough that a row in the middle of being moved from one post to
     * another is never mistaken for one nothing came back for. Every path that
     * files media sets a `space_id`, so both keys are null only after a detach,
     * and a detach stamps `updated_at` on its way past.
     */
    private const UNREACHABLE_DAYS = 1;

    private const PREFIXES = ['uploads', 'media', 'imports'];

    public function handle(): int
    {
        $disk = Storage::disk('s3');
        $dryRun = (bool) $this->option('dry-run');

        $rows = $this->pruneUnreachableRows($dryRun);

        if ($rows > 0) {
            $this->line(sprintf('%s %d unreachable row(s)', $dryRun ? 'Would delete' : 'Deleted', $rows));
        }

        [$paths, $directories] = $this->keepSets();

        $deleted = 0;
        $bytes = 0;

        foreach (self::PREFIXES as $prefix) {
            $orphans = [];

            /** @var StorageAttributes $item */
            foreach ($disk->listContents($prefix, true) as $item) {
                if (! $item->isFile() || ! $this->isOrphan($item, $paths, $directories)) {
                    continue;
                }

                $orphans[] = $item->path();
                $bytes += (int) $item->fileSize();
            }

            if ($orphans === []) {
                continue;
            }

            $deleted += count($orphans);
            $this->line(sprintf('%s/: %d object(s)', $prefix, count($orphans)));

            if (! $dryRun) {
                $disk->delete($orphans);
            }
        }

        $this->info(sprintf(
            '%s %d orphaned object(s), %s.',
            $dryRun ? 'Would prune' : 'Pruned',
            $deleted,
            $this->megabytes($bytes),
        ));

        return self::SUCCESS;
    }

    /**
     * Whether nothing accounts for this object any more, and it is old enough
     * to be sure of that.
     *
     * An object whose age the disk will not state is kept. The listing carries
     * it for both disks we run on, and a sweep that cannot tell how old
     * something is has no business deleting it.
     *
     * @param  array<string, true>  $paths
     * @param  array<string, true>  $directories
     */
    private function isOrphan(StorageAttributes $item, array $paths, array $directories): bool
    {
        $path = $item->path();

        $days = match (true) {
            /** Ingest moves the object to `media/`, so no row ever points here. */
            str_starts_with($path, 'uploads/') => self::UPLOAD_DAYS,

            /** Checked ahead of `media/`, which it sits inside. */
            str_starts_with($path, 'media/derivatives/') => isset($directories[dirname($path)])
                ? null
                : self::DERIVATIVE_DAYS,

            str_starts_with($path, 'media/'), str_starts_with($path, 'imports/') => isset($paths[$path])
                ? null
                : self::ORIGINAL_DAYS,

            default => null,
        };

        if ($days === null) {
            return false;
        }

        $modified = $item->lastModified();

        return $modified !== null && $modified < now()->subDays($days)->getTimestamp();
    }

    /**
     * Delete the rows nothing can reach, before asking what the rows account
     * for.
     *
     * `Api\PostController::update` no longer leaves these behind, but every one
     * it stranded before that is still here, and a stranded row is not inert:
     * it shares the upload's `path`, so it goes on satisfying the keep-set
     * below on behalf of an asset nobody can see, list or delete. Swept first
     * so the same run collects what they were holding.
     *
     * Both keys null is the whole test. Every path that files media sets a
     * `space_id`, so a row in that state was detached rather than half-created.
     */
    private function pruneUnreachableRows(bool $dryRun): int
    {
        $unreachable = Media::query()
            ->whereNull('post_id')
            ->whereNull('space_id')
            ->where('updated_at', '<', now()->subDays(self::UNREACHABLE_DAYS));

        return $dryRun ? $unreachable->count() : $unreachable->delete();
    }

    /**
     * What every surviving row accounts for: the object it points at, and the
     * directory of copies resized from that object.
     *
     * The derivative half has to be built from this side rather than read off
     * the disk, because a directory name is a hash of a path rather than
     * anything that can be looked up — {@see PublishMediaPreparer} keys copies
     * by the object so that replicas of one upload share them. Asking the class
     * that writes the key to state it keeps the two definitions from drifting.
     *
     * Rows filed against another disk are kept too. Their paths cannot collide
     * with anything here in practice, and keeping one object too many is the
     * side of that question to be wrong on.
     *
     * @return array{0: array<string, true>, 1: array<string, true>}
     */
    private function keepSets(): array
    {
        $paths = [];
        $directories = [];

        Media::query()
            ->select(['id', 'path'])
            ->whereNotNull('path')
            ->chunkById(1000, function ($rows) use (&$paths, &$directories): void {
                foreach ($rows as $row) {
                    $paths[$row->path] = true;
                    $directories[PublishMediaPreparer::derivativeDirectory($row)] = true;
                }
            });

        return [$paths, $directories];
    }

    private function megabytes(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / 1024 / 1024, 1), '0'), '.').'MB';
    }
}
