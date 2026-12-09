<?php

namespace App\Support;

/**
 * Recognises a TikTok publish id — the handle for an upload job, which posts
 * published before TikTokPublishDriver stopped passing one off as a video id
 * still carry under `metadata.platform_id`.
 *
 * It matters because /v2/video/query/ answers a request carrying one with a
 * 400, refusing every id in it, so a single such post cost its whole chunk of
 * 20 their metrics every four hours. TikTok forms these ids as
 * `v_<source>~v2…` — `v_pub_url~`, `v_pub_file~`, `v_inbox_url~`,
 * `v_inbox_file~` — and a video id looks nothing like it.
 */
class TikTokPublishId
{
    /** Normalize TikTok's int64 status result without passing through a float. */
    public static function videoId(array $status): ?string
    {
        $id = $status['data']['publicaly_available_post_id'][0] ?? null;

        return (is_int($id) && $id > 0) || (is_string($id) && $id !== '')
            ? (string) $id
            : null;
    }

    public static function matches(mixed $value): bool
    {
        return is_string($value)
            && str_starts_with($value, 'v_')
            && str_contains($value, '~');
    }
}
