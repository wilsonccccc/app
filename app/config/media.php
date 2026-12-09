<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cloudflare image transformations
    |--------------------------------------------------------------------------
    |
    | When enabled, image URLs served from the media host are rewritten to use
    | Cloudflare's on-the-fly resizing (/cdn-cgi/image/...). This requires the
    | "Transformations" feature to be enabled on the zone serving the media
    | host. When disabled, original URLs are served unchanged, so this can be
    | toggled off instantly without any other change.
    |
    */

    'transform' => [
        'enabled' => env('CF_IMAGE_TRANSFORM', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Upload limits
    |--------------------------------------------------------------------------
    |
    | Images and video are limited for opposite reasons, so read them that way.
    |
    | An image that is too big for a network is fixed rather than refused: the
    | publisher resizes a copy to that network's spec on the way out (see the
    | `publish` table below), leaving the library holding the original. So the
    | image numbers here are not platform limits at all — they are the point
    | past which we cannot process the file ourselves, and the pixel count is
    | the one that matters: GD decodes to width × height × 4 bytes whatever the
    | file weighs, so a 12 MB 80 MP PNG costs far more memory than a 100 MB
    | 20 MP JPEG.
    |
    | `max_pixels` did not always say that. It was set at 36,152,320 — which is
    | LinkedIn's documented ceiling, not ours — and so refused at upload what
    | one network refuses at publish, including the picture an iPhone takes:
    | 6048×8064 is 48.8 MP. That number now lives in `publish.linkedin` with
    | the rest of LinkedIn's rules, where being over it costs a resize like
    | everything else there. What is left here is what the resize itself costs.
    |
    | Measured on that same photo, against the most expensive spec in the table
    | (X at 5 MB with no width cap, so the whole frame is scaled): 452 MB
    | resident, 2.3 s. Instagram's 1440px cap costs 272 MB and 0.4 s, the scale
    | landing before the weight passes begin. Facebook, Pinterest and TikTok
    | pay nothing at all — nothing about that photo is over their spec, so it
    | is never decoded. Each of them once per spec, cached on the disk.
    |
    | So raise `max_pixels` only alongside the memory of the worker running
    | PublishPost, and know that GD allocates outside PHP's `memory_limit`:
    | overshooting is an OOM kill rather than an exception. 60 MP is where it
    | sits because that is the whole of what a phone camera shoots — 48.8 MP on
    | an iPhone, 50.3 MP on a full-resolution Pixel — and a photo is what keeps
    | arriving here.
    |
    | `max_bytes` is the looser of the pair and bounds only the string read off
    | the disk before anything is decoded. It sits above the heaviest target in
    | the `publish` table, so nothing can clear it and still go out unresized
    | on weight.
    |
    | Video has no such escape — we have no transcoder — so its numbers are the
    | strictest of what the networks actually accept.
    |
    | Enforced in three places off this single definition: in the composer
    | (shared to the client by HandleInertiaRequests), when a post is saved
    | (MediaResolver), and once more before publishing (PublishPost).
    |
    | Aspect ratio is absent from these globals for the same reason it always
    | was — the platforms disagree far too much on it for one rule — but it is
    | no longer left to the platform. Instagram is the one network that
    | genuinely refuses on it, and it is judged per target in `publish_image`
    | below, which is the only way it can be judged.
    |
    | Where the video numbers come from (verified August 2026):
    |
    | - Width: Threads documents a hard maximum of "1920 horizontal pixels".
    |   Width only — no network caps height, and one would be wrong anyway: a
    |   plain 1080×1920 vertical video is 1920 tall and entirely fine.
    | - Bytes: X caps video at 512 MB; Threads and Instagram allow 1 GB.
    | - Duration: X's 140 seconds, well under Threads' 300.
    |
    */

    'limits' => [

        /*
         * The point past which we will not take a file at all, checked when the
         * upload URL is signed and again when the object is filed.
         *
         * Far above the publishing limits on purpose. An upload lands whatever
         * its size so the user can see what they picked and be told why it will
         * not publish; this only turns away the absurd — the 300 MB export, the
         * multi-gigabyte screen recording — before it costs anyone the upload.
         */
        'upload' => [
            'image' => (int) env('MEDIA_UPLOAD_IMAGE_MAX_BYTES', 100 * 1024 * 1024),
            'video' => (int) env('MEDIA_UPLOAD_VIDEO_MAX_BYTES', 2 * 1024 * 1024 * 1024),
        ],

        'mimes' => [
            'image/jpeg',
            'image/png',
            'image/webp',
            'video/mp4',
            'video/quicktime',
        ],

        'image' => [
            'max_bytes' => (int) env('MEDIA_IMAGE_MAX_BYTES', 32 * 1024 * 1024),
            'max_pixels' => (int) env('MEDIA_IMAGE_MAX_PIXELS', 60_000_000),
        ],

        'video' => [
            'max_bytes' => (int) env('MEDIA_VIDEO_MAX_BYTES', 512 * 1024 * 1024),
            'max_width' => (int) env('MEDIA_VIDEO_MAX_WIDTH', 1920),
            'max_duration' => (int) env('MEDIA_VIDEO_MAX_DURATION', 140),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Per-network publish targets
    |--------------------------------------------------------------------------
    |
    | What each network accepts for a still image. Used only on the way out, by
    | PublishMediaPreparer: an image over one of these gets a copy resized to
    | that spec, so a photo too heavy for X goes to X resized — and to LinkedIn
    | resized too, since it asks for the same 5 MB and therefore takes the very
    | same copy — while Pinterest still gets it at full size. This is the one
    | place per-network knowledge is free — the post already knows which
    | account it is going to.
    |
    | Nothing here belongs in the composer. Judging an attachment against seven
    | networks before knowing which are selected is what we deliberately did not
    | build; this table exists because by publish time the question is settled.
    |
    | `max_width` is set only where a network documents a hard ceiling. Meta
    | scales anything wider than 1440 down itself, so we hand it 1440 rather
    | than make it do the work. TikTok documents "Maximum 1080p" for photos;
    | conservatively fit both axes inside 1080px, preserving aspect ratio.
    | https://developers.tiktok.com/docs/en/content-posting-api-media-transfer-guide
    | Other networks keep their dimensions unless a pixel or byte cap applies.
    |
    | `max_pixels` is the same kind of ceiling drawn around the whole frame
    | rather than one axis, and LinkedIn is the only network that draws one:
    | 36,152,320 pixels, documented. It cannot be said as a width, because the
    | same budget is 8500px on a landscape photo and 4700 on a portrait one, so
    | a width standing in for it would have to assume a shape and would refuse
    | the other. The resizer scales both axes by the square root of how far
    | over the frame is instead, which meets the budget and keeps the shape.
    |
    | `mimes` is the same kind of rule as the numbers above it, and is answered
    | the same way: a file outside the list gets a copy rather than a refusal.
    | That copy is JPEG, because JPEG is the only thing the resizer encodes — so
    | a list here that did not contain it would state a rule we cannot satisfy.
    | Both Meta surfaces are quoted: Instagram, "JPEG is the only image format
    | supported"; Threads, "JPEG and PNG image types are the officially
    | supported formats for image posts". TikTok's media transfer guide names
    | "WebP and JPEG" for photo posts, so WebP is listed to spare it a decode it
    | does not need. Transparency does not survive that copy — an alpha channel
    | lands on white — which is worth less than the post going out, since the
    | alternative for a PNG on Instagram is a refused container.
    |
    | TikTok refuses out of band, which is what made it the expensive one to
    | leave unlisted: it answers the init call 200 with a publish id and only
    | fails the format check while pulling the file, so a PNG surfaces as a
    | FAILED status poll (file_format_check_failed) rather than a rejected post.
    |
    | A network with no `mimes` is one whose accepted formats we have not
    | verified, so we convert nothing for it. That is not a claim it takes
    | anything: `limits.mimes` still decides what may be uploaded at all.
    |
    | Verified August 2026. An unlisted network is left alone entirely.
    |
    */

    'publish' => [
        'instagram' => ['max_bytes' => 8 * 1024 * 1024, 'max_width' => 1440, 'mimes' => ['image/jpeg']],
        'threads' => ['max_bytes' => 8 * 1024 * 1024, 'max_width' => 1440, 'mimes' => ['image/jpeg', 'image/png']],
        'facebook' => ['max_bytes' => 10 * 1024 * 1024, 'max_width' => null],
        'x' => ['max_bytes' => 5 * 1024 * 1024, 'max_width' => null],
        'linkedin' => ['max_bytes' => 5 * 1024 * 1024, 'max_width' => null, 'max_pixels' => 36_152_320],
        'pinterest' => ['max_bytes' => 20 * 1024 * 1024, 'max_width' => null],
        'tiktok' => ['max_bytes' => 20 * 1024 * 1024, 'max_width' => 1080, 'max_height' => 1080, 'mimes' => ['image/jpeg', 'image/webp']],
    ],

    /*
    |--------------------------------------------------------------------------
    | Per-network video ceilings
    |--------------------------------------------------------------------------
    |
    | Overrides for networks whose video limits sit above `limits.video`. Those
    | globals are the strictest common denominator — the 140 seconds is X's
    | ceiling — so a network that takes more has to say so here or its users
    | are refused on somebody else's behalf.
    |
    | Only the keys a network actually raises need listing; anything absent
    | falls back to `limits.video`. Merged by MediaLimits::publishLimits(), and
    | shared with the composer through MediaLimits::toArray() so the client
    | refuses on the same numbers the server does.
    |
    | A post targeting several networks is judged by the strictest of them: one
    | file goes to all of them, so it has to clear all of them.
    |
    */

    'publish_video' => [

        /*
         * YouTube Shorts run to three minutes. Long-form YouTube runs to
         * twelve hours, but `limits.upload.video` and PublishPost's own job
         * budget both give out long before that, so 180 is the honest ceiling
         * to advertise until those move too.
         */
        'youtube' => ['max_duration' => 180],

    ],

    /*
    |--------------------------------------------------------------------------
    | Per-network image shape
    |--------------------------------------------------------------------------
    |
    | The one rule in this file that is a refusal rather than a repair, which is
    | why it is kept out of `publish` above: everything in that table describes
    | a copy we make so the image goes out anyway, and nothing we can do to a
    | file changes the shape its author framed.
    |
    | Instagram is the only network that hard-rejects on it — error 36003,
    | subcode 2207009, "The submitted image with aspect ratio {x} cannot be
    | published", for anything outside 4:5 to 1.91:1.
    |
    | Video is deliberately absent. Meta documents no aspect rejection for it,
    | and the subcode above names an image; applied to video this rule would
    | refuse the 9:16 reel that is Instagram's most ordinary upload.
    |
    | Width over height, so 4:5 portrait is 0.8 and 1.91:1 landscape is 1.91.
    |
    | Judged against the accounts a post is actually going to, because the same
    | file is fine on every other network: a selection that is entirely
    | Instagram is refused outright, and a mixed one is warned about and left to
    | publish everywhere else. That is also why nothing here gates saving — a
    | 422 would refuse the LinkedIn copy on Instagram's behalf.
    |
    | Verified against Meta's error reference, August 2026.
    |
    */

    'publish_image' => [

        'instagram' => ['min_aspect' => 0.8, 'max_aspect' => 1.91],

    ],

];
