<?php

namespace App\Contracts;

use App\Enums\PostKind;
use App\Models\Account;

/**
 * @phpstan-type ImportedMedia array{source_id: string, type: \App\Enums\MediaType, source_url: string, mime: string|null}
 * @phpstan-type ImportedPost array{platform_id: string, permalink: string|null, text: string, published_at: \Illuminate\Support\Carbon, kind: PostKind, media: array<int, ImportedMedia>}
 */
interface ImportDriver
{
    /**
     * Fetch a single post by its platform id, normalized for import.
     * Returns null when the post is a skipped kind (e.g. a reply or repost).
     *
     * @return ImportedPost|null
     */
    public function fetch(Account $account, string $platformId): ?array;

    /**
     * List the account's own posts published within the last $days, with
     * skipped kinds already filtered out and paging followed internally.
     *
     * @return array<int, ImportedPost>
     */
    public function recent(Account $account, int $days): array;

    /**
     * The post kinds this driver excludes from import.
     *
     * @return array<int, PostKind>
     */
    public function skips(): array;
}
